<?php

namespace App\Http\Controllers\Backend;

use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Services\RecruitmentDemandWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\RoleProfile\Models\JobCategory;

/** Tổ chức nhập và sửa nhu cầu của mình; người thẩm định (AreaScope) xem và xác nhận nhu cầu trong địa bàn. */
class RecruitmentDemandController extends Controller
{
    private const QUANTITY = ['required', 'integer', 'min:1', 'max:999999'];

    public function __construct(private readonly RecruitmentDemandWriter $writer) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['period' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::enum(RecruitmentDemandStatus::class)]]);
        $periods = ReportingPeriod::orderByDesc('starts_on')->get();
        $period  = ($filters['period'] ?? null) ? $periods->firstWhere('id', $filters['period']) ?? abort(404) : $periods->first();
        $area    = AreaScope::for($request->user());
        $all     = $this->visible($area)->where('period_id', $period?->id);

        return view('backend.recruitment-demands.index', [
            'periods'  => $periods,
            'period'   => $period,
            'organizations' => AreaScope::allOrganizations($request->user()) ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'reviews'  => $area->reviewsDemands(),
            'editable' => $period?->status === ReportingPeriodStatus::Draft,
            'status'   => $filters['status'] ?? null,
            'totals'   => (clone $all)->toBase()->groupBy('status')->selectRaw('status, SUM(quantity) n')->pluck('n', 'status'),
            'demands'  => $all->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->with(['organization:id,name', 'jobCategory:id,code,name', 'ward', 'dataSource:id,name', 'confirmer:id,name'])
                ->orderBy('created_at')->orderBy('id')->paginate(50)->withQueryString(),
            'jobs'     => JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
            'wards'    => Ward::where('province_code', config('reporting.province_code'))->where('is_active', true)->orderBy('name')->get(['ward_code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf(AreaScope::allOrganizations($request->user())), 'nullable', 'uuid', 'exists:organizations,id'],
            'period_id'       => ['required', 'uuid', 'exists:reporting_periods,id'],
            'job_category_id' => ['required', 'uuid', 'exists:job_categories,id'],
            'ward_code'       => ['required', Rule::exists('wards', 'ward_code')->where('is_active', true)],
            'quantity'        => self::QUANTITY,
        ], ['job_category_id.required' => 'Chọn nghề cần tuyển.', 'ward_code.required' => 'Chọn xã nơi làm việc.', 'quantity.*' => 'Số lượng phải là số nguyên từ 1 trở lên.']);

        return $this->attempt(fn () => $this->writer->create(
            AreaScope::allOrganizations($request->user()) ? $data['organization_id'] : $this->organizationId(), $data['period_id'], $data['job_category_id'], $data['ward_code'], (int) $data['quantity'], $request->user(),
        ), 'Đã thêm nhu cầu tuyển dụng.');
    }

    public function update(Request $request, string $demand): RedirectResponse
    {
        $quantity = (int) $request->validate(['quantity' => self::QUANTITY], ['quantity.*' => 'Số lượng phải là số nguyên từ 1 trở lên.'])['quantity'];

        return $this->attempt(fn () => $this->writer->changeQuantity($this->find($demand), $quantity, $request->user()), 'Đã sửa số lượng.');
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

    private function attempt(Closure $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return back()->with('success', $message);
    }
}
