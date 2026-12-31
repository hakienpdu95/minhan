<?php

namespace App\Http\Controllers\Backend;

use App\Enums\QualificationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Models\Ward;
use App\Rules\ProvinceOfWard;
use App\Services\JobRequirementHints;
use App\Services\RecruitmentDemandWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\CurrentPeriod;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\RoleProfile\Models\JobCategory;

/** Tổ chức nhập và sửa nhu cầu của mình; người thẩm định (AreaScope) xem và xác nhận nhu cầu trong địa bàn. */
class RecruitmentDemandController extends Controller
{
    use ListsRecords;

    private const MESSAGES = [
        'job_category_id.required' => 'Chọn nghề cần tuyển.',
        'ward_code.required'       => 'Chọn xã nơi làm việc.',
        'quantity.*'               => 'Số lượng phải là số nguyên từ 1 trở lên.',
        'salary_min.*'             => 'Lương thấp nhất phải là số đồng/tháng.',
        'salary_max.*'             => 'Lương cao nhất phải là số đồng/tháng.',
        'needed_by.*'              => 'Thời điểm cần người không đúng định dạng ngày.',
        'required_skills.max'      => 'Yêu cầu kỹ năng tối đa 500 ký tự.',
    ];

    public function __construct(private readonly RecruitmentDemandWriter $writer) {}

    public function index(Request $request): View
    {
        $status  = $request->validate(['status' => ['nullable', Rule::enum(RecruitmentDemandStatus::class)]])['status'] ?? null;
        $period  = CurrentPeriod::get();
        $area    = AreaScope::for($request->user());
        $all     = $this->visible($area)->where('period_id', $period?->id);

        return view('backend.recruitment-demands.index', [
            'period'   => $period,
            'reviews'  => $area->reviewsDemands(),
            'editable' => $period?->status === ReportingPeriodStatus::Draft,
            'status'   => $status,
            'totals'   => (clone $all)->toBase()->groupBy('status')->selectRaw('status, COUNT(*) demands, SUM(quantity) people')->get()->keyBy('status'),
            'demands'  => $this->sorted($all->when($status, fn ($q) => $q->where('status', $status))
                ->when($this->term(), fn ($q, $term) => $q->where(fn ($w) => $w->whereHas('jobCategory', fn ($j) => $j->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->orWhereHas('ward', fn ($d) => $d->where('name', 'like', $term))->orWhereHas('organization', fn ($o) => $o->where('name', 'like', $term)))), [
                        'job'          => JobCategory::select('code')->whereColumn('job_categories.id', 'recruitment_demands.job_category_id'),
                        'ward'         => Ward::select('name')->whereColumn('wards.ward_code', 'recruitment_demands.ward_code'),
                        'organization' => Organization::select('name')->whereColumn('organizations.id', 'recruitment_demands.organization_id'),
                        'quantity'     => 'quantity', 'status' => 'status',
                    ])
                ->with(['organization:id,name', 'jobCategory:id,code,name', 'ward.province', 'confirmer:id,name', 'competencies:id'])
                ->orderBy('created_at')->orderBy('id')->paginate($this->perPage())->withQueryString(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form(null, CurrentPeriod::get());
    }

    public function edit(Request $request, string $demand): View|RedirectResponse
    {
        $found = $this->find($demand)->load(['period', 'organization:id,name', 'jobCategory:id,code,name', 'ward.province', 'competencies:id,code,name']);
        if ($found->status !== RecruitmentDemandStatus::Planned || $found->period->status !== ReportingPeriodStatus::Draft) {
            return redirect()->route('backend.recruitment-demands.show', $found)->withErrors('Chỉ sửa được nhu cầu còn dự kiến, trong kỳ đang nhập.');
        }
        CurrentPeriod::remember($found->period_id);

        return $this->form($found, $found->period);
    }

    public function show(Request $request, string $demand): View
    {
        $user  = $request->user();
        $found = $this->find($demand)->load(['period', 'organization:id,name', 'jobCategory.parent', 'ward.province', 'dataSource:id,name', 'importBatch', 'enterer:id,name', 'confirmer:id,name', 'competencies:id,code,name']);
        CurrentPeriod::remember($found->period_id);
        $editable   = $found->period->status === ReportingPeriodStatus::Draft;
        $manages    = $editable && $user->can('demand.manage');
        $confirms   = $editable && $user->can('demand.confirm');
        $planned    = $found->status === RecruitmentDemandStatus::Planned;
        $confirmed  = $found->status === RecruitmentDemandStatus::Confirmed;
        $mayOrder   = $user->can('training_order.place') && ($found->organization_id === TenantContext::getOrganizationId() || AreaScope::allOrganizations($user));

        return view('backend.recruitment-demands.show', [
            'demand'   => $found,
            'may'      => [
                'edit'    => $manages && $planned,
                'cancel'  => $manages && ($planned || ($confirms && $confirmed)),
                'confirm' => $confirms && $planned && $found->entered_by !== $user->id,
                'reopen'  => $confirms && ! $planned,
                'order'   => $mayOrder && $confirmed,
            ],
            'ownEntry' => $confirms && $planned && $found->entered_by === $user->id,
            'next'     => $confirms ? $this->nextToConfirm($found, $user) : null,
            'previous' => RecruitmentDemand::withoutTenant()->where($found->only(['organization_id', 'job_category_id', 'ward_code']))->where('status', '!=', RecruitmentDemandStatus::Cancelled)
                ->with('period')->whereHas('period', fn ($q) => $q->where('starts_on', '<', $found->period->starts_on))->get()->sortByDesc('period.starts_on')->first(),
            'orders'   => $mayOrder || $user->can('training_data.view')
                ? TrainingOrder::where('recruitment_demand_id', $found->id)->when(! $mayOrder, fn ($q) => $q->whereNotNull('sent_at'))->with('provider:id,name')->latest()->latest('id')->get() : null,
            'history'  => ActivityLog::forSubject($found)->where('action', 'like', 'recruitment\_demand.%')->with(['contexts', 'causer'])->oldest('id')->get(),
        ]);
    }

    /** Gợi ý yêu cầu khi chọn nghề. */
    public function hints(Request $request, JobRequirementHints $hints): JsonResponse
    {
        $id = $request->validate(['job' => ['required', 'uuid']])['job'];

        return response()->json($hints->for(JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->findOrFail($id), $this->hintOrganization()));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf(AreaScope::allOrganizations($request->user())), 'nullable', 'uuid', 'exists:organizations,id'],
            'period_id'       => ['required', 'uuid', 'exists:reporting_periods,id'],
            'job_category_id' => ['required', 'uuid', 'exists:job_categories,id'],
            'province_code'   => ['nullable', 'digits:2', new ProvinceOfWard],
            'ward_code'       => ['required', Rule::exists('wards', 'ward_code')->where('is_active', true)],
            ...$this->details(),
        ], self::MESSAGES);

        $organizationId = AreaScope::allOrganizations($request->user()) ? $data['organization_id'] : $this->organizationId();
        try {
            $demand = $this->writer->create($organizationId, $data['period_id'], $data['job_category_id'], $data['ward_code'], Arr::only($data, RecruitmentDemand::DETAILS), $request->user(), $data['competency_ids'] ?? []);
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        // Khai liền nhiều nghề cho cùng một nơi làm việc: giữ lại tổ chức, tỉnh và xã.
        return $request->input('next') === 'another'
            ? redirect()->route('backend.recruitment-demands.create', ['period' => $demand->period_id])->withInput($request->only(['organization_id', 'province_code', 'ward_code']))->with('success', 'Đã thêm nhu cầu. Nhập tiếp nghề khác.')
            : redirect()->route('backend.recruitment-demands.show', $demand)->with('success', 'Đã thêm nhu cầu tuyển dụng.');
    }

    public function update(Request $request, string $demand): RedirectResponse
    {
        $found   = $this->find($demand);
        $details = $request->validate($this->details(), self::MESSAGES);

        return $this->attempt(fn () => $this->writer->update($found, Arr::only($details, RecruitmentDemand::DETAILS), $request->user(), $request->has('has_competencies') ? $details['competency_ids'] ?? [] : null), 'Đã sửa nhu cầu.',
            route('backend.recruitment-demands.show', $found));
    }

    public function cancel(Request $request, string $demand): RedirectResponse
    {
        $found = $this->find($demand);
        // Dòng đã xác nhận chỉ người có quyền xác nhận mới được hủy.
        abort_if($found->status === RecruitmentDemandStatus::Confirmed && $request->user()->cannot('demand.confirm'), 403);

        return $this->attempt(fn () => $this->writer->cancel($found, $request->user()), 'Đã hủy nhu cầu.');
    }

    public function reopen(Request $request, string $demand): RedirectResponse
    {
        return $this->attempt(fn () => $this->writer->reopen($this->find($demand), $request->user()), 'Đã đưa về dự kiến.');
    }

    /** Xác nhận nhiều dòng một lần; một dòng không hợp lệ thì không dòng nào được xác nhận. */
    public function confirm(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:50'], 'ids.*' => ['uuid', 'distinct']], ['ids.required' => 'Chọn ít nhất một dòng để xác nhận.'])['ids'];

        return $this->attempt(fn () => DB::transaction(function () use ($ids, $request) {
            foreach ($ids as $id) {
                $this->writer->confirm($this->find($id), $request->user());
            }
        }), 'Đã xác nhận ' . count($ids) . ' dòng.');
    }

    /** Biểu mẫu chung cho thêm và sửa; khi sửa thì tổ chức, nghề và nơi làm việc cố định. */
    private function form(?RecruitmentDemand $demand, ?ReportingPeriod $period): View
    {
        $many = AreaScope::allOrganizations(request()->user());

        return view('backend.recruitment-demands.form', [
            'demand'        => $demand,
            'period'        => $period,
            'organizations' => $many && ! $demand ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'jobs'          => $demand ? collect() : JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
            'competencies'  => app(JobRequirementHints::class)->competencies($demand->organization_id ?? $this->hintOrganization())
                ->concat($demand?->competencies ?? [])->unique('id')->sortBy('code')->values(),
            // Vừa bị báo trùng: dẫn thẳng tới dòng đã có.
            'existing'      => ! $demand && session()->has('errors') && is_string(old('job_category_id')) && is_string(old('ward_code'))
                ? $this->visible(AreaScope::for(request()->user()))->where('period_id', $period?->id)->where('job_category_id', old('job_category_id'))->where('ward_code', old('ward_code'))
                    ->when($many, fn ($q) => $q->where('organization_id', old('organization_id')))->first() : null,
        ]);
    }

    /** Dòng chờ kế tiếp theo thứ tự danh sách; hết thì quay lại đầu. */
    private function nextToConfirm(RecruitmentDemand $demand, User $user): ?RecruitmentDemand
    {
        return $this->visible(AreaScope::for($user))->where('period_id', $demand->period_id)->where('status', RecruitmentDemandStatus::Planned)->whereKeyNot($demand->id)
            ->where(fn ($q) => $q->whereNull('entered_by')->orWhere('entered_by', '!=', $user->id))
            ->orderByRaw('(created_at, id) > (?, ?) DESC', [$demand->getRawOriginal('created_at'), $demand->id])->orderBy('created_at')->orderBy('id')->first();
    }

    /** Super-admin nhập thay nhiều tổ chức, chưa biết tổ chức nào thì chỉ dùng danh mục chung. */
    private function hintOrganization(): string
    {
        return AreaScope::allOrganizations(request()->user()) ? '' : $this->organizationId();
    }

    private function details(): array
    {
        return [
            'quantity'                => ['required', 'integer', 'min:1', 'max:999999'],
            'salary_min'              => ['nullable', 'integer', 'min:0'],
            'salary_max'              => ['nullable', 'integer', 'min:0'],
            'min_qualification_level' => ['nullable', Rule::enum(QualificationLevel::class)],
            'required_skills'         => ['nullable', 'string', 'max:500'],
            'needed_by'               => ['nullable', 'date_format:Y-m-d'],
            'competency_ids'          => ['nullable', 'array', 'max:20'],
            'competency_ids.*'        => ['uuid', 'distinct'],
        ];
    }

    private function find(string $id): RecruitmentDemand
    {
        return $this->visible(AreaScope::for(request()->user()))->findOrFail($id);
    }

    private function visible(AreaScope $area): Builder
    {
        return $area->reviewsDemands()
            ? $area->limitDemands(RecruitmentDemand::withoutTenant())
            : RecruitmentDemand::where('organization_id', $this->organizationId());
    }

    private function organizationId(): string
    {
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }

    private function attempt(Closure $action, string $message, ?string $next = null): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return ($next ? redirect($next) : back())->with('success', $message);
    }
}
