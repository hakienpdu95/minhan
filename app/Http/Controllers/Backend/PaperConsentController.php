<?php

namespace App\Http\Controllers\Backend;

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
        ]);
        [$user, $period, $state] = [$request->user(), CurrentPeriod::get(), $filters['state'] ?? null];

        $query = ($state ? $this->inState($state, $user, $period) : Consent::onPaperFor($user))
            ->when($filters['category'] ?? null, fn ($q, $category) => $q->whereHas('scopes', fn ($s) => $s->where('data_category', $category)->where('is_allowed', true)))
            ->when($this->term(), fn ($q, $term) => $q->where(fn ($w) => $w->where('proof_reference', 'like', $term)->orWhereHas('person', fn ($p) => $p->where('full_name', 'like', $term))));

        return view('backend.paper-consents.index', [
            'period'   => $period,
            'state'    => $state,
            'category' => $filters['category'] ?? null,
            'counts'   => ['all' => Consent::onPaperFor($user)->count()] + collect(self::STATES)->mapWithKeys(fn ($key) => [$key => $this->inState($key, $user, $period)->count()])->all(),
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

    /** Có số định danh và lịch sử đồng ý của một người nên mỗi lần mở đều ghi nhật ký. */
    public function show(Request $request, string $consent): Response
    {
        [$user, $period] = [$request->user(), CurrentPeriod::get()];
        $consent = Consent::onPaperFor($user)->with(['scopes', 'organization:id,name', 'recorder:id,name', 'person.identifiers', 'person.consents'])->findOrFail($consent);
        DB::transaction(fn () => ActivityLogger::record('privacy', 'consent.viewed', $consent, ['actor_id' => $user->id]));
        $profiles = $user->can('labor.view') && $consent->allows(DataCategory::LaborProfile)
            ? AreaScope::for($user)->limitLaborProfiles(LaborProfile::query())->where('person_id', $consent->person_id)->with('period')->get()->sortByDesc('period.starts_on') : null;

        return response()->view('backend.paper-consents.show', [
            'consent'     => $consent,
            'period'      => $period,
            'profiles'    => $profiles,
            'others'      => Consent::onPaperFor($user)->where('person_id', $consent->person_id)->whereKeyNot($consent->id)->with('person.consents')->latest('granted_at')->latest('id')->get(),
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
            'categories.*'    => ['distinct', Rule::enum(DataCategory::class)],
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
        $consent = Consent::onPaperFor($request->user())->active()->findOrFail($consent);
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
    private function inState(string $state, User $user, ?ReportingPeriod $period): Builder
    {
        return match ($state) {
            'active'   => Consent::onPaperFor($user)->active(),
            'waiting'  => $period ? PeriodFlow::awaitingProfile($user, $period) : Consent::onPaperFor($user)->whereRaw('0 = 1'),
            'expiring' => Consent::onPaperFor($user)->active()->where('expires_at', '<=', now()->addDays(self::EXPIRING_DAYS)),
            'ended'    => Consent::onPaperFor($user)->where(fn ($q) => $q->whereNotNull('withdrawn_at')->orWhere('expires_at', '<=', now())),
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
