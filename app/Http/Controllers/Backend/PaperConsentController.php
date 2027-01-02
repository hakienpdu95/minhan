<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\PaperConsentRecorder;
use App\Services\PeriodFlow;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\CurrentPeriod;
use App\Support\TwinConsent;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\Organization\Services\MembershipSyncService;
use Modules\RoleProfile\Models\JobPosition;

class PaperConsentController extends Controller
{
    use ListsRecords;

    private const EXPIRING_DAYS = 30;

    /** Nhóm phiếu xem được trên danh sách; mỗi nhóm là một ô số liệu đầu trang. */
    private const STATES = ['active', 'waiting', 'expiring', 'ended'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'state'    => ['nullable', Rule::in(self::STATES)],
            'category' => ['nullable', Rule::enum(DataCategory::class)],
            'purpose'  => ['nullable', Rule::enum(ConsentPurpose::class)->only(ConsentPurpose::onPaper())],
        ]);
        [$user, $period, $state] = [$request->user(), CurrentPeriod::get(), $filters['state'] ?? null];
        $purpose = ConsentPurpose::from($filters['purpose'] ?? ConsentPurpose::LaborStatistics->value);

        $query = ($state ? $this->inState($state, $user, $period, $purpose) : Consent::onPaperFor($user, $purpose))
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->whereHas('scopes', fn ($s) => $s->where('data_category', $category)->where('is_allowed', true)))
            ->when($this->term(), fn ($q, $term) => $q->where(fn ($w) => $w->where('proof_reference', 'like', $term)->orWhereHas('person', fn ($p) => $p->where('full_name', 'like', $term))));

        return view('backend.paper-consents.index', [
            'period'   => $period,
            'state'    => $state,
            'purpose'  => $purpose,
            'category' => $filters['category'] ?? null,
            'counts'   => ['all' => Consent::onPaperFor($user, $purpose)->count()] + collect(self::STATES)->mapWithKeys(fn ($key) => [$key => $this->inState($key, $user, $period, $purpose)->count()])->all(),
            'mayEnter' => $this->mayEnter($request, $period),
            'mayView'  => $user->can('labor.view'),
            'manyOrganizations' => $this->allOrganizations(),
            'consents' => $this->sorted($query, ['name' => Person::select('full_name')->whereColumn('persons.id', 'consents.person_id'), 'signed' => 'granted_at', 'expires' => 'expires_at'])
                ->with(['person.identifiers', 'person.consents', 'scopes', 'organization:id,name', 'person.laborProfiles' => fn ($q) => AreaScope::for($user)->limitLaborProfiles($q->getQuery())->where('period_id', $period?->id)])
                ->latest('created_at')->latest('id')->paginate($this->perPage())->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('backend.paper-consents.create', [
            'mayEnter'      => $this->mayEnter($request, CurrentPeriod::get()),
            'organizations' => $this->allOrganizations() ? Organization::orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    /** Phiếu Bản sao số: chọn đúng dòng hồ sơ trong đơn vị, gồm cả dòng đã gộp. */
    public function createTwin(Request $request): View
    {
        $organization = $this->allOrganizations()
            ? Organization::find($request->validate(['organization_id' => ['nullable', 'uuid']])['organization_id'] ?? null)
            : Organization::findOrFail($this->organizationId());

        return view('backend.paper-consents.create-twin', [
            'organization'  => $organization,
            'organizations' => $this->allOrganizations() ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'people'        => $organization ? Person::activeIn($organization->id)->orderBy('full_name')->orderBy('id')->get(['id', 'full_name', 'merged_into_person_id']) : collect(),
            'selected'      => is_string($request->query('person')) ? $request->query('person') : '',
            'missing'       => $organization ? TwinConsent::missingHolders($organization->id)->count() : 0,
        ]);
    }

    public function storeTwin(Request $request, PaperConsentRecorder $recorder): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf($this->allOrganizations()), 'nullable', 'uuid', 'exists:organizations,id'],
            'person_id'       => ['required', 'uuid'],
            'proof_reference' => ['required', 'string', 'max:255'],
            'signed_on'       => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on'      => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ], ['person_id.required' => 'Chọn người ký phiếu.', 'signed_on.before_or_equal' => 'Ngày ký không được ở tương lai.', 'expires_on.after' => 'Phiếu đã hết hạn thì không ghi nhận được.']);
        $organization = Organization::findOrFail($this->allOrganizations() ? $data['organization_id'] : $this->organizationId());
        $row          = Person::activeIn($organization->id)->find($data['person_id']);
        if ($row === null) {
            return back()->withErrors('Không tìm thấy người này trong đơn vị.')->withInput();
        }

        try {
            $consent = $recorder->recordTwin($organization, $request->user(), $row, $data['proof_reference'], Carbon::parse($data['signed_on'])->startOfDay(),
                isset($data['expires_on']) ? Carbon::parse($data['expires_on'])->endOfDay() : null);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        $message = "Đã ghi nhận phiếu {$consent->proof_reference} của {$row->full_name}.";

        return $request->input('next') === 'another'
            ? redirect()->route('backend.people.index', ['state' => 'no_consent'] + ($this->allOrganizations() ? ['organization_id' => $organization->id] : []))->with('success', $message)
            : redirect()->route('backend.paper-consents.show', $consent)->with('success', $message);
    }

    /** Đưa một người chưa có tài khoản vào đơn vị, từng người một, khi đơn vị đã xác nhận bằng giấy. */
    public function addMember(Request $request, string $consent, MembershipSyncService $memberships): RedirectResponse
    {
        $consent = Consent::onPaperFor($request->user(), null)->active()->with(['person', 'organization'])->findOrFail($consent);
        $data    = $request->validate([
            'reference'   => ['required', 'string', 'max:255'],
            'position_id' => ['nullable', 'uuid', Rule::exists('job_positions', 'id')->where('organization_id', $consent->organization_id)->whereNull('deleted_at')],
        ], ['reference.required' => 'Nhập mã giấy xác nhận của đơn vị.', 'position_id.exists' => 'Vị trí này không thuộc đơn vị.']);

        try {
            $memberships->joinWithoutAccount($consent->person, $consent->organization, $data['reference'], $request->user(), $data['position_id'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return back()->with('success', "Đã thêm {$consent->person->full_name} vào {$consent->organization->name}.");
    }

    /** Có số định danh và lịch sử đồng ý của một người nên mỗi lần mở đều ghi nhật ký. */
    public function show(Request $request, string $consent): Response
    {
        [$user, $period] = [$request->user(), CurrentPeriod::get()];
        $consent = Consent::onPaperFor($user, null)->with(['scopes', 'organization:id,name', 'recorder:id,name', 'person.identifiers', 'person.consents'])->findOrFail($consent);
        DB::transaction(fn () => ActivityLogger::record('privacy', 'consent.viewed', $consent, ['actor_id' => $user->id]));
        $profiles = $user->can('labor.view') && $consent->allows(DataCategory::LaborProfile)
            ? AreaScope::for($user)->limitLaborProfiles(LaborProfile::query())->where('person_id', $consent->person_id)->with('period')->get()->sortByDesc('period.starts_on') : null;

        return response()->view('backend.paper-consents.show', [
            'consent'     => $consent,
            'period'      => $period,
            'profiles'    => $profiles,
            'others'      => Consent::onPaperFor($user, $consent->purpose)->where('person_id', $consent->person_id)->whereKeyNot($consent->id)->with('person.consents')->latest('granted_at')->latest('id')->get(),
            'isMember'    => Person::activeIn($consent->organization_id)->whereKey($consent->person_id)->exists(),
            'positions'   => JobPosition::where('organization_id', $consent->organization_id)->orderBy('name')->get(['id', 'name']),
            'withdrawals' => ActivityLog::forSubject($consent)->action('consent.withdrawn')->with(['contexts', 'causer'])->oldest('id')->get(),
            'mayEnter'    => $this->mayEnter($request, $period) && $consent->allows(DataCategory::LaborProfile) && ! $profiles?->contains('period_id', $period->id),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, PaperConsentRecorder $recorder): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf($this->allOrganizations()), 'nullable', 'uuid', 'exists:organizations,id'],
            'full_name'       => ['required', 'string', 'max:255'],
            'national_id'     => ['required', 'digits:12'],
            'categories'      => ['required', 'array'],
            'categories.*'    => ['distinct', Rule::enum(DataCategory::class)->only(ConsentPurpose::LaborStatistics->categories())],
            'proof_reference' => ['required', 'string', 'max:255'],
            'signed_on'       => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on'      => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ], [
            'national_id.digits'        => 'Số định danh cá nhân phải gồm đúng 12 chữ số.',
            'categories.required'       => 'Chọn ít nhất một nhóm dữ liệu.',
            'signed_on.before_or_equal' => 'Ngày ký không được ở tương lai.',
            'expires_on.after'          => 'Phiếu đã hết hạn thì không ghi nhận được.',
        ]);

        try {
            $consent = $recorder->record(
                Organization::findOrFail($this->allOrganizations() ? $data['organization_id'] : $this->organizationId()), $request->user(), $data['full_name'], $data['national_id'],
                array_map(DataCategory::from(...), array_values($data['categories'])), $data['proof_reference'],
                Carbon::parse($data['signed_on'])->startOfDay(),
                isset($data['expires_on']) ? Carbon::parse($data['expires_on'])->endOfDay() : null,
            );
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput($request->except('national_id'));
        }

        $message = "Đã ghi nhận phiếu {$consent->proof_reference}.";
        if ($request->input('next') === 'another') {
            return redirect()->route('backend.paper-consents.create')->withInput($request->only('organization_id'))->with('success', $message);
        }
        // Còn phiếu trên tay thì nhập luôn hồ sơ của đúng người đó, không phải gõ lại số định danh.
        if ($request->input('next') === 'profile' && $request->user()->can('labor.manage') && $consent->allows(DataCategory::LaborProfile)) {
            return redirect()->route('backend.labor-profiles.create', ['consent' => $consent->id])->with('success', $message . ' Nhập tiếp hồ sơ.');
        }

        return redirect()->route('backend.paper-consents.show', $consent)->with('success', $message);
    }

    public function withdraw(Request $request, string $consent): RedirectResponse
    {
        $consent = Consent::onPaperFor($request->user(), null)->active()->findOrFail($consent);
        $data    = $request->validate([
            'reference' => ['required', 'string', 'max:255'],
            'category'  => ['nullable', Rule::enum(DataCategory::class)],
        ], ['reference.required' => 'Nhập mã phiếu yêu cầu rút lại.']);

        try {
            $consent->withdraw(
                $request->user(), isset($data['category']) ? [DataCategory::from($data['category'])] : [], $data['reference'],
            );
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', 'Đã ghi nhận rút lại đồng ý. Có hiệu lực ngay.');
    }

    /** @return Builder<Consent> */
    private function inState(string $state, User $user, ?ReportingPeriod $period, ConsentPurpose $purpose): Builder
    {
        return match ($state) {
            'active'   => Consent::onPaperFor($user, $purpose)->active(),
            'waiting'  => $period && $purpose === ConsentPurpose::LaborStatistics ? PeriodFlow::awaitingProfile($user, $period) : Consent::onPaperFor($user, $purpose)->whereRaw('0 = 1'),
            'expiring' => Consent::onPaperFor($user, $purpose)->active()->where('expires_at', '<=', now()->addDays(self::EXPIRING_DAYS)),
            'ended'    => Consent::onPaperFor($user, $purpose)->where(fn ($q) => $q->whereNotNull('withdrawn_at')->orWhere('expires_at', '<=', now())),
        };
    }

    private function mayEnter(Request $request, ?ReportingPeriod $period): bool
    {
        return $period?->status === ReportingPeriodStatus::Draft && $request->user()->can('labor.manage');
    }

    private function allOrganizations(): bool
    {
        return AreaScope::allOrganizations(request()->user());
    }

    private function organizationId(): string
    {
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }
}
