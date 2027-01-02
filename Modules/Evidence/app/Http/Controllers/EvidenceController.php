<?php

namespace Modules\Evidence\Http\Controllers;

use App\Models\Person;
use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use App\Support\TwinConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Actions\DestroyEvidenceAction;
use Modules\Evidence\Actions\UploadEvidenceFileAction;
use Modules\Evidence\Actions\WithdrawEvidenceAction;
use Modules\Evidence\Data\UploadEvidenceFileData;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceSourceCategory;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceFile;
use Modules\Evidence\Support\EvidenceReview;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\Evidence\Support\SubmissionGuide;
use Modules\Organization\Services\MembershipSyncService;

class EvidenceController extends Controller
{
    public function __construct(private readonly MembershipSyncService $membershipSyncService)
    {
        $this->authorizeResource(Evidence::class, 'evidence');
    }

    public function index(Request $request)
    {
        $this->membershipSyncService->ensurePerson($request->user());
        $user = $request->user();

        $verificationCounts = Evidence::query()
            ->handledBy($user)
            ->join('evidence_verifications', 'evidence_verifications.evidence_id', '=', 'evidences.id')
            ->selectRaw('evidence_verifications.verification_status, count(*) as total')
            ->groupBy('evidence_verifications.verification_status')
            ->pluck('total', 'verification_status');

        $stats = [
            'total'    => Evidence::query()->handledBy($user)->count(),
            'verified' => (int) ($verificationCounts[EvidenceVerificationStatus::Verified->value] ?? 0)
                + (int) ($verificationCounts[EvidenceVerificationStatus::PartiallyVerified->value] ?? 0),
            'pending'  => (int) ($verificationCounts[EvidenceVerificationStatus::Pending->value] ?? 0),
            'rejected' => (int) ($verificationCounts[EvidenceVerificationStatus::Rejected->value] ?? 0)
                + (int) ($verificationCounts[EvidenceVerificationStatus::Revoked->value] ?? 0)
                + (int) ($verificationCounts[EvidenceVerificationStatus::Expired->value] ?? 0),
            'storage_used_bytes' => (int) EvidenceFile::query()
                ->whereHas('evidence', fn ($q) => $q->handledBy($user))
                ->sum('file_size_bytes'),
        ];

        $intakeStatuses = collect(EvidenceIntakeStatus::cases())
            ->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])
            ->all();

        $verificationStatuses = collect(EvidenceVerificationStatus::cases())
            ->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])
            ->all();

        return view('evidence::evidences.index', compact('stats', 'intakeStatuses', 'verificationStatuses') + ['mayHelp' => EvidenceSubmissionPolicy::staffMaySubmit($user)]);
    }

    public function show(Evidence $evidence)
    {
        $evidence->assertReadableBy(auth()->user());
        $this->recordAccess($evidence, 'viewed');

        $evidence->load([
            'files.latestScan',
            'source',
            'person',
            'organization',
            'submitter',
            'verification.verifier',
            'stateTransitions' => fn ($q) => $q->latest('transitioned_at'),
            'stateTransitions.transitionedByUser',
            'clarificationRequests' => fn ($q) => $q->latest('created_at'),
            'clarificationRequests.replies.attachedFile',
            'criterionMappings.criterion.proficiencyLevel.competencyVersion.competency',
            'resubmittedFrom',
            'resubmissions',
        ]);

        $user      = auth()->user();
        $isOwner   = (bool) $user->person?->owns($evidence->person_id);
        $canVerify = $user->can('verify', $evidence) && ! $evidence->isWithdrawnByOwner();

        $usage     = EvidenceReview::usage($evidence, $user, $isOwner);

        return view('evidence::evidences.show', [
            'evidence'  => $evidence,
            'isOwner'   => $isOwner,
            'canVerify' => $canVerify,
            'standing'  => EvidenceReview::standing($evidence, $isOwner, $canVerify),
            'usage'     => $usage,
            'steps'     => EvidenceReview::steps($evidence, $usage->isNotEmpty()),
            // Tiêu chí gắn được: theo yêu cầu vị trí người này đang giữ, như lúc nộp.
            'guide'     => collect(SubmissionGuide::for($evidence->person->groupIds(), [$evidence->organization_id])['profiles'])->values(),
        ]);
    }

    public function create(Request $request)
    {
        $resubmitOf = null;
        if ($request->filled('resubmit_of')) {
            $resubmitOf = Evidence::with('verification')
                ->where('id', $request->string('resubmit_of'))
                ->whereIn('person_id', Person::groupOf($request->user()->person?->id))
                ->first();

            if (! $resubmitOf?->isReplaceable()) {
                abort(403, 'Minh chứng gốc không hợp lệ để nộp lại.');
            }
        }

        $user          = $request->user();
        $person        = $this->membershipSyncService->ensurePerson($user);
        $organizations = $resubmitOf ? Organization::whereKey($resubmitOf->organization_id)->get() : $person->currentOrganizations();
        // Thiếu đồng ý thì không nộp được: báo ngay lúc mở trang, không để người nộp điền xong, chọn tệp xong mới biết.
        $consented = $organizations->filter(fn (Organization $o) => TwinConsent::allows($person->id, $o->id))->values();
        // Nộp thay: đơn vị phải cho phép; chỉ hiện người đang thuộc đơn vị và chưa bị gộp vào dòng khác.
        $onBehalfOf = ! $resubmitOf && EvidenceSubmissionPolicy::staffMaySubmit($user)
            ? Person::activeIn($user->current_organization_id)->whereNull('merged_into_person_id')->whereKeyNot($person->id)->orderBy('full_name')->get(['id', 'full_name'])
            : null;
        $ownersWithConsent = $onBehalfOf === null ? [] : TwinConsent::peopleIn($user->current_organization_id, $onBehalfOf->modelKeys());

        return view('evidence::evidences.create', compact('resubmitOf', 'organizations', 'consented', 'onBehalfOf', 'ownersWithConsent') + [
            'categories' => EvidenceCategory::cases(),
            'sources'    => EvidenceSourceCategory::forSubmitter(),
            'guide'      => $this->guideFor($person, $consented->modelKeys(), $ownersWithConsent, $user->current_organization_id),
        ]);
    }

    /** Khóa của targets là "người|đơn vị"; phần người để trống nghĩa là chính người đang nộp. */
    private function guideFor(Person $person, array $ownOrganizations, array $others, ?string $organizationId): array
    {
        $own   = SubmissionGuide::for($person->groupIds(), $ownOrganizations);
        $staff = $others === [] ? ['targets' => [], 'profiles' => []] : SubmissionGuide::for($others, [$organizationId]);

        return [
            'targets'  => collect($own['targets'])->mapWithKeys(fn (string $id, string $key) => ['|' . Str::after($key, '|') => $id])->all() + $staff['targets'],
            'profiles' => $own['profiles'] + $staff['profiles'],
        ];
    }

    public function store(Request $request, UploadEvidenceFileAction $action): RedirectResponse
    {
        $request->validate(['person_id' => ['nullable', 'uuid']]);
        $user     = $request->user();
        $onBehalf = $request->input('person_id');
        // Ngoài phạm vi thì báo như không có, để không dò được ai đang có trong hệ thống.
        $person = $onBehalf === null
            ? $this->membershipSyncService->ensurePerson($user)
            : Person::activeIn($user->current_organization_id)->whereNull('merged_into_person_id')->find($onBehalf);
        if ($person === null) {
            throw ValidationException::withMessages(['person_id' => 'Không tìm thấy người này trong đơn vị của bạn.']);
        }
        // Nộp thay luôn là nộp cho đơn vị của người nộp, không lấy giá trị gửi lên.
        $input = $request->all();
        $data  = UploadEvidenceFileData::validateAndCreate($onBehalf === null ? $input : ['organization_id' => $user->current_organization_id] + $input);

        try {
            $evidence = $action->handle($person, $data, $user);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['error' => $e->getMessage()]);
        }
        if ($onBehalf !== null) {
            return redirect()->route('backend.evidences.create')->with('success', "Đã nộp minh chứng \"{$evidence->title}\" thay cho {$person->full_name}.");
        }
        $fileCount = $evidence->files()->count();

        return redirect()->route('backend.evidences.index')
            ->with('success', 'Đã nộp minh chứng "' . $evidence->title . '" (' . $fileCount . ' tệp). Hệ thống đang kiểm tra tệp, sau đó người xác minh của đơn vị sẽ duyệt.');
    }

    public function download(Evidence $evidence, EvidenceFile $file)
    {
        $this->authorize('view', $evidence);

        abort_unless($file->evidence_id === $evidence->id, 404);
        abort_unless($file->isValid(), 404);
        $evidence->assertReadableBy(auth()->user());

        $this->recordAccess($evidence, 'downloaded', ['file_id' => $file->id]);

        return Storage::disk($file->storage_disk)->download($file->file_path, $file->original_file_name, [
            'X-Content-Type-Options' => 'nosniff', // download() đã đặt Content-Disposition: attachment
            'Cache-Control'          => 'private, no-store',
        ]);
    }

    public function destroy(Evidence $evidence, DestroyEvidenceAction $action): RedirectResponse
    {
        try {
            $title = $action->handle($evidence);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.evidences.index')
            ->with('success', 'Đã xóa minh chứng "' . $title . '".');
    }

    public function withdraw(Request $request, Evidence $evidence, WithdrawEvidenceAction $action): RedirectResponse
    {
        $this->authorize('withdraw', $evidence);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Vui lòng nhập lý do thu hồi.', 'reason.max' => 'Lý do dài quá 255 ký tự.']);

        try {
            $action->handle($evidence, $request->user(), $data['reason']);
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['error' => $e->getMessage()]);
        }

        return redirect()->route('backend.evidences.show', $evidence)->with('success', 'Đã thu hồi minh chứng "' . $evidence->title . '".');
    }

    /** Người khác xem hoặc tải minh chứng của ai thì phải ghi lại; chủ minh chứng tự xem thì không. */
    private function recordAccess(Evidence $evidence, string $action, array $context = []): void
    {
        if (! auth()->user()->person?->owns($evidence->person_id)) {
            DB::transaction(fn () => ActivityLogger::record('evidence', $action, $evidence, $context));
        }
    }
}
