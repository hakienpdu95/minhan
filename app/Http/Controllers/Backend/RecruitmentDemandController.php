<?php

namespace App\Http\Controllers\Backend;

use App\Enums\QualificationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Services\JobRequirementHints;
use App\Services\RecruitmentDemandWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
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
use Modules\RoleProfile\Models\JobCategory;

/** Tổ chức nhập và sửa nhu cầu của mình; người thẩm định (AreaScope) xem và xác nhận nhu cầu trong địa bàn. */
class RecruitmentDemandController extends Controller
{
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

    public function index(Request $request, JobRequirementHints $hints): View
    {
        $filters = $request->validate(['period' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::enum(RecruitmentDemandStatus::class)], 'edit' => ['nullable', 'uuid']]);
        $periods = ReportingPeriod::orderByDesc('starts_on')->get();
        $period  = ($filters['period'] ?? null) ? $periods->firstWhere('id', $filters['period']) ?? abort(404) : $periods->first();
        $area    = AreaScope::for($request->user());
        $all     = $this->visible($area)->where('period_id', $period?->id);

        $editing = ($filters['edit'] ?? null) ? (clone $all)->where('status', RecruitmentDemandStatus::Planned)->with(['jobCategory:id,code,name', 'ward', 'competencies:id,code,name'])->findOrFail($filters['edit']) : null;

        return view('backend.recruitment-demands.index', [
            'periods'  => $periods,
            'period'   => $period,
            'organizations' => AreaScope::allOrganizations($request->user()) ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'reviews'  => $area->reviewsDemands(),
            'editing'  => $editing,
            'competencies' => $hints->competencies($this->organizationId())->concat($editing?->competencies ?? [])->unique('id')->sortBy('code')->values(),
            'editable' => $period?->status === ReportingPeriodStatus::Draft,
            'status'   => $filters['status'] ?? null,
            'totals'   => (clone $all)->toBase()->groupBy('status')->selectRaw('status, SUM(quantity) n')->pluck('n', 'status'),
            'demands'  => $all->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->with(['organization:id,name', 'jobCategory:id,code,name', 'ward', 'dataSource:id,name', 'confirmer:id,name', 'competencies:id,code,name'])
                ->orderBy('created_at')->orderBy('id')->paginate(50)->withQueryString(),
            'jobs'     => JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
            'wards'    => Ward::where('province_code', config('reporting.province_code'))->where('is_active', true)->orderBy('name')->get(['ward_code', 'name']),
        ]);
    }

    /** Gợi ý yêu cầu khi chọn nghề. */
    public function hints(Request $request, JobRequirementHints $hints): JsonResponse
    {
        $id = $request->validate(['job' => ['required', 'uuid']])['job'];

        return response()->json($hints->for(JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->findOrFail($id), $this->organizationId()));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf(AreaScope::allOrganizations($request->user())), 'nullable', 'uuid', 'exists:organizations,id'],
            'period_id'       => ['required', 'uuid', 'exists:reporting_periods,id'],
            'job_category_id' => ['required', 'uuid', 'exists:job_categories,id'],
            'ward_code'       => ['required', Rule::exists('wards', 'ward_code')->where('is_active', true)],
            ...$this->details(),
        ], self::MESSAGES);

        return $this->attempt(fn () => $this->writer->create(
            AreaScope::allOrganizations($request->user()) ? $data['organization_id'] : $this->organizationId(), $data['period_id'], $data['job_category_id'], $data['ward_code'], Arr::only($data, RecruitmentDemand::DETAILS), $request->user(), $data['competency_ids'] ?? [],
        ), 'Đã thêm nhu cầu tuyển dụng.');
    }

    public function update(Request $request, string $demand): RedirectResponse
    {
        $found   = $this->find($demand);
        $details = $request->validate($this->details(), self::MESSAGES);

        return $this->attempt(fn () => $this->writer->update($found, Arr::only($details, RecruitmentDemand::DETAILS), $request->user(), $request->has('has_competencies') ? $details['competency_ids'] ?? [] : null), 'Đã sửa nhu cầu.',
            route('backend.recruitment-demands.index', ['period' => $found->period_id]));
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
