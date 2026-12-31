<?php

namespace Modules\Evidence\Http\Controllers;

use App\Models\Person;
use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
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
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\Organization\Services\MembershipSyncService;

class EvidenceController extends Controller
{
    public function __construct(private readonly MembershipSyncService $membershipSyncService)
    {
        $this->authorizeResource(Evidence::class, 'evidence');
    }

    public function index(Request $request)
    {
        $person = $this->membershipSyncService->ensurePerson($request->user());

        $verificationCounts = Evidence::query()
            ->whereIn('person_id', $person->groupIds())
            ->join('evidence_verifications', 'evidence_verifications.evidence_id', '=', 'evidences.id')
            ->selectRaw('evidence_verifications.verification_status, count(*) as total')
            ->groupBy('evidence_verifications.verification_status')
            ->pluck('total', 'verification_status');

        $stats = [
            'total'    => Evidence::whereIn('person_id', $person->groupIds())->count(),
            'verified' => (int) ($verificationCounts[EvidenceVerificationStatus::Verified->value] ?? 0)
                + (int) ($verificationCounts[EvidenceVerificationStatus::PartiallyVerified->value] ?? 0),
            'pending'  => (int) ($verificationCounts[EvidenceVerificationStatus::Pending->value] ?? 0),
            'rejected' => (int) ($verificationCounts[EvidenceVerificationStatus::Rejected->value] ?? 0)
                + (int) ($verificationCounts[EvidenceVerificationStatus::Revoked->value] ?? 0)
                + (int) ($verificationCounts[EvidenceVerificationStatus::Expired->value] ?? 0),
            'storage_used_bytes' => (int) EvidenceFile::query()
                ->whereHas('evidence', fn ($q) => $q->whereIn('person_id', $person->groupIds()))
                ->sum('file_size_bytes'),
        ];

        $intakeStatuses = collect(EvidenceIntakeStatus::cases())
            ->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])
            ->all();

        $verificationStatuses = collect(EvidenceVerificationStatus::cases())
            ->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])
            ->all();

        return view('evidence::evidences.index', compact('stats', 'intakeStatuses', 'verificationStatuses'));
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
            'verification',
            'stateTransitions' => fn ($q) => $q->latest('transitioned_at'),
            'stateTransitions.transitionedByUser',
            'clarificationRequests' => fn ($q) => $q->latest('created_at'),
            'clarificationRequests.replies.attachedFile',
            'criterionMappings.criterion.proficiencyLevel.competencyVersion.competency',
            'resubmittedFrom',
            'resubmissions',
        ]);

        return view('evidence::evidences.show', compact('evidence'));
    }

    public function create(Request $request)
    {
        $sourceCategories = collect(EvidenceSourceCategory::cases())
            ->map(fn ($c) => ['value' => $c->value, 'text' => $c->label()])
            ->all();

        $evidenceCategories = collect(EvidenceCategory::cases())
            ->map(fn ($c) => ['value' => $c->value, 'text' => $c->label()])
            ->all();

        $resubmitOf = null;
        if ($request->filled('resubmit_of')) {
            $resubmitOf = Evidence::with('verification')
                ->where('id', $request->string('resubmit_of'))
                ->whereIn('person_id', Person::groupOf($request->user()->person?->id))
                ->first();

            $rejectable = ['rejected', 'revoked'];
            if (! $resubmitOf || ! $resubmitOf->verification || ! in_array($resubmitOf->verification->verification_status->value, $rejectable, true)) {
                abort(403, 'Minh chứng gốc không hợp lệ để nộp lại.');
            }
        }

        $user          = $request->user();
        $person        = $this->membershipSyncService->ensurePerson($user);
        $organizations = $resubmitOf ? Organization::whereKey($resubmitOf->organization_id)->get() : $person->currentOrganizations();
        // Nộp thay: đơn vị phải cho phép; chỉ hiện người đang thuộc đơn vị và chưa bị gộp vào dòng khác.
        $onBehalfOf = ! $resubmitOf && EvidenceSubmissionPolicy::staffMaySubmit($user)
            ? Person::activeIn($user->current_organization_id)->whereNull('merged_into_person_id')->whereKeyNot($person->id)->orderBy('full_name')->get(['id', 'full_name'])
            : null;

        return view('evidence::evidences.create', compact('sourceCategories', 'evidenceCategories', 'resubmitOf', 'organizations', 'onBehalfOf'));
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
            ->with('success', 'Đã tải lên minh chứng "' . $evidence->title . '" (' . $fileCount . ' tệp), đang chờ kiểm tra định dạng.');
    }

    public function download(Evidence $evidence, EvidenceFile $file)
    {
        $this->authorize('view', $evidence);

        abort_unless($file->evidence_id === $evidence->id, 404);
        abort_unless($file->isValid(), 404);
        $evidence->assertReadableBy(auth()->user());

        $this->recordAccess($evidence, 'downloaded', ['file_id' => $file->id]);

        return Storage::disk($file->storage_disk)->download($file->file_path, $file->original_file_name);
    }

    public function preview(Evidence $evidence, EvidenceFile $file)
    {
        $this->authorize('view', $evidence);

        abort_unless($file->evidence_id === $evidence->id, 404);
        abort_unless($file->isValid(), 404);
        $evidence->assertReadableBy(auth()->user());

        return Storage::disk($file->storage_disk)->response($file->file_path, $file->original_file_name, [
            'Content-Type' => $file->mime_type,
        ]);
    }

    public function downloadAll(Evidence $evidence)
    {
        $this->authorize('view', $evidence);

        $evidence->assertReadableBy(auth()->user());
        $files = $evidence->files()->with('latestScan')->get()->filter(fn (EvidenceFile $f) => $f->isValid());

        abort_if($files->isEmpty(), 404);

        $this->recordAccess($evidence, 'downloaded', ['files' => $files->count()]);

        $zipPath = tempnam(sys_get_temp_dir(), 'evidence_') . '.zip';

        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $file) {
            $zip->addFromString($file->original_file_name, Storage::disk($file->storage_disk)->get($file->file_path));
        }
        $zip->close();

        return response()->download($zipPath, Str::slug($evidence->title) . '.zip')->deleteFileAfterSend(true);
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
