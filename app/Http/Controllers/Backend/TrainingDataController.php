<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicMajor;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Services\TrainingDataWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\RoleProfile\Models\JobCategory;

/** Cơ sở đào tạo khai ngành đang dạy, chỉ tiêu, số tốt nghiệp và thiết bị của mình; Sở Nội vụ chỉ xem, toàn tỉnh. */
class TrainingDataController extends Controller
{
    public const TYPES = ['offerings' => TrainingOffering::class, 'equipment' => TrainingEquipment::class];

    private const MESSAGES = [
        'organization_id.required'   => 'Chọn tổ chức.',
        'academic_major_id.required' => 'Chọn ngành, nghề đào tạo.',
        'name.required'              => 'Nhập tên thiết bị.',
        'name.max'                   => 'Tên thiết bị tối đa 255 ký tự.',
        'enrollment_quota.*'         => 'Chỉ tiêu tuyển sinh phải là số nguyên từ 0 đến 999.999.',
        'graduates.*'                => 'Số tốt nghiệp phải là số nguyên từ 0 đến 999.999.',
        'quantity.*'                 => 'Số lượng phải là số nguyên từ 0 đến 999.999.',
        'usable_quantity.*'          => 'Số còn sử dụng được phải là số nguyên từ 0 đến 999.999.',
    ];

    public function __construct(private readonly TrainingDataWriter $writer) {}

    public function index(Request $request): View
    {
        $filters  = $request->validate(['period' => ['nullable', 'uuid'], 'type' => ['nullable', Rule::in(array_keys(self::TYPES))], 'edit' => ['nullable', 'uuid']]);
        $type     = $filters['type'] ?? 'offerings';
        $periods  = ReportingPeriod::orderByDesc('starts_on')->get();
        $period   = ($filters['period'] ?? null) ? $periods->firstWhere('id', $filters['period']) ?? abort(404) : $periods->first();
        $user     = $request->user();
        $province = AreaScope::allOrganizations($user) || $user->can('training_data.view');
        $all      = ($province ? self::TYPES[$type]::withoutTenant() : self::TYPES[$type]::where('organization_id', $this->organizationId()))
            ->where('period_id', $period?->id);
        $sums     = $type === 'offerings' ? ['enrollment_quota', 'graduates'] : ['quantity', 'usable_quantity'];
        $editing  = ($filters['edit'] ?? null) && $user->can('training_data.manage') ? $this->editable($type)->where('period_id', $period?->id)->findOrFail($filters['edit']) : null;

        return view('backend.training-data.index', [
            'type'          => $type,
            'periods'       => $periods,
            'period'        => $period,
            'province'      => $province,
            'canManage'     => $period?->status === ReportingPeriodStatus::Draft && $user->can('training_data.manage'),
            'ownId'         => AreaScope::allOrganizations($user) ? null : TenantContext::getOrganizationId(),
            'organizations' => AreaScope::allOrganizations($user) ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'editing'       => $editing,
            'major'         => AcademicMajor::find(old('academic_major_id', $editing?->academic_major_id)),
            'totals'        => (clone $all)->toBase()->selectRaw("SUM({$sums[0]}) a, SUM({$sums[1]}) b")->first(),
            'rows'          => $all->with(['organization:id,name', 'academicMajor', 'dataSource:id,name', ...($type === 'offerings' ? ['jobCategory:id,code,name'] : [])])
                ->orderBy('created_at')->orderBy('id')->paginate(50)->withQueryString(),
            'jobs'          => $type === 'offerings' ? JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']) : null,
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf(AreaScope::allOrganizations($request->user())), 'nullable', 'uuid', 'exists:organizations,id'],
            'period_id'       => ['required', 'uuid', 'exists:reporting_periods,id'],
            ...($type === 'offerings' ? ['academic_major_id' => ['required', 'uuid']] : []),
            ...$this->details($type),
        ], self::MESSAGES);
        $organizationId = AreaScope::allOrganizations($request->user()) ? $data['organization_id'] : $this->organizationId();
        unset($data['organization_id']);

        return $this->attempt(fn () => $this->writer->create(self::TYPES[$type], $organizationId, $data['period_id'], $data, $request->user()),
            'Đã thêm.', $type, $data['period_id']);
    }

    public function update(Request $request, string $type, string $record): RedirectResponse
    {
        $found = $this->editable($type)->findOrFail($record);
        $data  = $request->validate($this->details($type), self::MESSAGES);

        return $this->attempt(fn () => $this->writer->update($found, $data, $request->user()), 'Đã lưu.', $type, $found->period_id);
    }

    public function destroy(Request $request, string $type, string $record): RedirectResponse
    {
        $found = $this->editable($type)->findOrFail($record);

        return $this->attempt(fn () => $this->writer->delete($found, $request->user()), 'Đã xóa.', $type, $found->period_id);
    }

    private function details(string $type): array
    {
        $count = ['integer', 'min:0', 'max:999999'];

        return $type === 'offerings' ? [
            'job_category_id'  => ['nullable', 'uuid', 'exists:job_categories,id'],
            'enrollment_quota' => ['nullable', ...$count],
            'graduates'        => ['nullable', ...$count],
        ] : [
            'name'              => ['required', 'string', 'max:255'],
            'academic_major_id' => ['nullable', 'uuid'],
            'quantity'          => ['required', ...$count],
            'usable_quantity'   => ['nullable', ...$count],
        ];
    }

    /** Quyền xem toàn tỉnh không kéo theo quyền sửa số của tổ chức khác. */
    private function editable(string $type): Builder
    {
        return AreaScope::allOrganizations(request()->user())
            ? self::TYPES[$type]::withoutTenant()
            : self::TYPES[$type]::where('organization_id', $this->organizationId());
    }

    private function organizationId(): string
    {
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }

    private function attempt(Closure $action, string $message, string $type, string $periodId): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return redirect()->route('backend.training-data.index', ['type' => $type, 'period' => $periodId])->with('success', $message);
    }
}
