<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ReportingPeriodStatus;
use App\Enums\TrainingDataStatus;
use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\AcademicMajor;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\TrainingDataWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\CurrentPeriod;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\RoleProfile\Models\JobCategory;

/** Cơ sở đào tạo khai ngành đang dạy, chỉ tiêu, số tốt nghiệp và thiết bị của mình; Sở Nội vụ xem và xác nhận, toàn tỉnh. */
class TrainingDataController extends Controller
{
    use ListsRecords;

    public const TYPES = ['offerings' => TrainingOffering::class, 'equipment' => TrainingEquipment::class];

    /** Cột bỏ trống được nhưng thiếu thì số liệu kém dùng: không so được với nhu cầu, không biết máy còn chạy không. */
    private const GAPS = ['offerings' => 'job_category_id', 'equipment' => 'usable_quantity'];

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
        $filters = $request->validate(['type' => ['nullable', Rule::in(array_keys(self::TYPES))], 'status' => ['nullable', Rule::enum(TrainingDataStatus::class)], 'gap' => ['nullable', 'boolean']]);
        $type    = $filters['type'] ?? 'offerings';
        $status  = $filters['status'] ?? null;
        $gap     = (bool) ($filters['gap'] ?? false);
        $period  = CurrentPeriod::get();
        $user    = $request->user();
        $all     = $this->visible($type)->where('period_id', $period?->id);
        $sums    = $type === 'offerings' ? ['enrollment_quota', 'graduates'] : ['quantity', 'usable_quantity'];
        $group   = fn (?Closure $only = null) => (clone $all)->when($only, $only)->toBase()->selectRaw("COUNT(*) n, SUM({$sums[0]}) a, SUM({$sums[1]}) b")->first();

        return view('backend.training-data.index', [
            'type'       => $type,
            'period'     => $period,
            'province'   => $this->province(),
            'canManage'  => $period?->status === ReportingPeriodStatus::Draft && $user->can('training_data.manage'),
            'canConfirm' => $period?->status === ReportingPeriodStatus::Draft && $user->can('training_data.confirm'),
            'status'     => $status,
            'gap'        => $gap,
            'ownId'      => TenantContext::getOrganizationId(),
            'groups'     => [
                'all'       => $group(),
                'pending'   => $group(fn ($q) => $q->where('status', TrainingDataStatus::Pending)),
                'confirmed' => $group(fn ($q) => $q->where('status', TrainingDataStatus::Confirmed)),
                'gap'       => $group(fn ($q) => $q->whereNull(self::GAPS[$type])),
            ],
            'rows'       => $this->sorted($all->when($status, fn ($q) => $q->where('status', $status))->when($gap, fn ($q) => $q->whereNull(self::GAPS[$type]))
                ->when($this->term(), fn ($q, $term) => $q->where(fn ($w) => $w->whereHas('academicMajor', fn ($m) => $m->where('name', 'like', $term)->orWhere('code', 'like', $term))
                    ->when($type === 'equipment', fn ($n) => $n->orWhere('name', 'like', $term), fn ($n) => $n->orWhereHas('jobCategory', fn ($j) => $j->where('name', 'like', $term)->orWhere('code', 'like', $term)))
                    ->orWhereHas('organization', fn ($o) => $o->where('name', 'like', $term)))), [
                        'name'         => $type === 'equipment' ? 'name' : AcademicMajor::select('name')->whereColumn('academic_majors.id', 'training_offerings.academic_major_id'),
                        'organization' => Organization::select('name')->whereColumn('organizations.id', (new (self::TYPES[$type]))->getTable() . '.organization_id'),
                        'first'        => $sums[0], 'second' => $sums[1], 'status' => 'status',
                    ])
                ->with(['organization:id,name', 'academicMajor', 'confirmer:id,name', ...($type === 'offerings' ? ['jobCategory:id,code,name'] : [])])
                ->orderBy('created_at')->orderBy('id')->paginate($this->perPage())->withQueryString(),
        ]);
    }

    public function create(string $type): View
    {
        return $this->form($type, null, CurrentPeriod::get());
    }

    public function edit(string $type, string $record): View|RedirectResponse
    {
        $found = $this->editable($type)->with(['period', 'organization:id,name', 'academicMajor'])->findOrFail($record);
        if ($found->status !== TrainingDataStatus::Pending || $found->period->status !== ReportingPeriodStatus::Draft) {
            return redirect()->route('backend.training-data.show', [$type, $found])->withErrors('Chỉ sửa được số liệu chờ xác nhận, trong kỳ đang nhập.');
        }
        CurrentPeriod::remember($found->period_id);

        return $this->form($type, $found, $found->period);
    }

    public function show(Request $request, string $type, string $record): View
    {
        $user      = $request->user();
        $offerings = $type === 'offerings';
        $found     = $this->visible($type)->with(['period', 'organization:id,name', 'academicMajor', 'dataSource:id,name', 'importBatch', 'enterer:id,name', 'confirmer:id,name', ...($offerings ? ['jobCategory:id,code,name'] : [])])->findOrFail($record);
        CurrentPeriod::remember($found->period_id);
        $editable = $found->period->status === ReportingPeriodStatus::Draft;
        $confirms = $editable && $user->can('training_data.confirm');
        $pending  = $found->status === TrainingDataStatus::Pending;
        $own      = AreaScope::allOrganizations($user) || $found->organization_id === TenantContext::getOrganizationId();
        $edits    = $editable && $pending && $own && $user->can('training_data.manage');
        $beside   = fn (string $model) => $model::withoutTenant()->where($found->only(['organization_id', 'period_id']));

        return view('backend.training-data.show', [
            'type'     => $type,
            'record'   => $found,
            'may'      => [
                'edit'    => $edits,
                'confirm' => $confirms && $pending && $found->entered_by !== $user->id,
                'reopen'  => $confirms && ! $pending,
            ],
            'ownEntry' => $confirms && $pending && $found->entered_by === $user->id,
            'next'     => $confirms ? $this->nextToConfirm($type, $found, $user) : null,
            'previous' => self::TYPES[$type]::withoutTenant()->where($found->only(['organization_id', $offerings ? 'academic_major_id' : 'name']))->with('period')
                ->whereHas('period', fn ($q) => $q->where('starts_on', '<', $found->period->starts_on))->get()->sortByDesc('period.starts_on')->first(),
            // Ngành thì kèm thiết bị của ngành và thiết bị dùng chung; thiết bị thì kèm ngành đang dùng nó.
            'related'  => $offerings
                ? $beside(TrainingEquipment::class)->where(fn ($q) => $q->where('academic_major_id', $found->academic_major_id)->orWhereNull('academic_major_id'))->orderByRaw('academic_major_id IS NULL')->orderBy('name')->get()
                : ($found->academic_major_id ? $beside(TrainingOffering::class)->where('academic_major_id', $found->academic_major_id)->with('academicMajor')->get() : null),
            'orders'   => $offerings && ($user->can('training_order.respond') || $user->can('training_data.view'))
                ? TrainingOrder::where('provider_id', $found->organization_id)->whereNotNull('sent_at')->where($found->only(['period_id', 'academic_major_id']))->with('organization:id,name')->latest()->latest('id')->get() : null,
            'taught'   => $offerings ? $found->competencies()->with(['competency:id,code,name', 'framework:id,code,version'])->get()->sortBy('competency.code') : null,
            'standards' => $offerings && $edits ? $this->writer->standards($found) : null,
            'jobs'     => $offerings && $edits ? $this->jobs() : null,
            'history'  => ActivityLog::forSubject($found)->whereIn('action', array_map(fn ($action) => "{$found->getTable()}.{$action}", ['created', 'updated', 'confirmed', 'reopened']))->with(['contexts', 'causer'])->oldest('id')->get(),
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

        try {
            $record = $this->writer->create(self::TYPES[$type], $organizationId, $data['period_id'], $data, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        // Khai liền nhiều dòng: giữ tổ chức; với thiết bị thì giữ cả ngành sử dụng.
        return $request->input('next') === 'another'
            ? redirect()->route('backend.training-data.create', ['type' => $type, 'period' => $record->period_id])
                ->withInput($request->only($type === 'offerings' ? ['organization_id'] : ['organization_id', 'academic_major_id']))->with('success', 'Đã thêm. Nhập tiếp dòng khác.')
            : redirect()->route('backend.training-data.show', [$type, $record])->with('success', $type === 'offerings' ? 'Đã thêm ngành.' : 'Đã thêm thiết bị.');
    }

    public function update(Request $request, string $type, string $record): RedirectResponse
    {
        $found = $this->editable($type)->findOrFail($record);
        $data  = $request->validate($this->details($type), self::MESSAGES);

        return $this->attempt(fn () => $this->writer->update($found, $data, $request->user()), 'Đã lưu.', route('backend.training-data.show', [$type, $found]));
    }

    public function destroy(Request $request, string $type, string $record): RedirectResponse
    {
        $found = $this->editable($type)->findOrFail($record);

        return $this->attempt(fn () => $this->writer->delete($found, $request->user()), 'Đã xóa.', route('backend.training-data.index', ['type' => $type, 'period' => $found->period_id]));
    }

    public function storeCompetency(Request $request, string $record): RedirectResponse
    {
        $found = $this->editable('offerings')->findOrFail($record);
        $data  = $request->validate(['standard' => ['required', 'string', 'regex:/^[0-9a-f-]{36}:[0-9a-f-]{36}$/'], 'entry_level' => ['required', 'integer', 'between:0,4'], 'exit_level' => ['required', 'integer', 'between:1,5']],
            ['standard.*' => 'Chọn năng lực.', 'entry_level.*' => 'Chọn cấp đầu vào.', 'exit_level.*' => 'Chọn cấp đầu ra.']);
        [$framework, $competency] = explode(':', $data['standard']);

        return $this->attempt(fn () => $this->writer->addCompetency($found, $framework, $competency, (int) $data['entry_level'], (int) $data['exit_level'], $request->user()), 'Đã thêm năng lực đầu ra.');
    }

    public function destroyCompetency(Request $request, string $record, string $competency): RedirectResponse
    {
        $found = $this->editable('offerings')->findOrFail($record);

        return $this->attempt(fn () => $this->writer->removeCompetency($found, $competency, $request->user()), 'Đã xóa năng lực đầu ra.');
    }

    /** Xác nhận nhiều dòng một lần; một dòng không hợp lệ thì không dòng nào được xác nhận. */
    public function confirm(Request $request, string $type): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:50'], 'ids.*' => ['uuid', 'distinct']], ['ids.required' => 'Chọn ít nhất một dòng để xác nhận.'])['ids'];

        return $this->attempt(fn () => DB::transaction(function () use ($ids, $type, $request) {
            foreach ($ids as $id) {
                $this->writer->confirm($this->visible($type)->findOrFail($id), $request->user());
            }
        }), 'Đã xác nhận ' . count($ids) . ' dòng.');
    }

    public function reopen(Request $request, string $type, string $record): RedirectResponse
    {
        return $this->attempt(fn () => $this->writer->reopen($this->visible($type)->findOrFail($record), $request->user()), 'Đã mở lại, cơ sở đào tạo sửa được dòng này.');
    }

    /** Biểu mẫu chung cho thêm và sửa. Khi sửa ngành đang dạy thì ngành cố định. */
    private function form(string $type, TrainingOffering|TrainingEquipment|null $record, ?ReportingPeriod $period): View
    {
        $many = AreaScope::allOrganizations(request()->user());

        return view('backend.training-data.form', [
            'type'          => $type,
            'record'        => $record,
            'period'        => $period,
            'organizations' => $many && ! $record ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'major'         => AcademicMajor::find(old('academic_major_id', $record?->academic_major_id)),
            'jobs'          => $type === 'offerings' ? $this->jobs() : null,
            'existing'      => $record || ! $period || ! session()->has('errors') ? null : $this->existing($type, $period, $many ? old('organization_id') : $this->organizationId()),
        ]);
    }

    /** Nghề chọn được cho một ngành. */
    private function jobs(): Collection
    {
        return JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']);
    }

    /** Dòng đã có trùng với số liệu vừa nhập, để dẫn người nhập tới đó. */
    private function existing(string $type, ReportingPeriod $period, mixed $organizationId): TrainingOffering|TrainingEquipment|null
    {
        [$column, $value] = $type === 'offerings' ? ['academic_major_id', old('academic_major_id')] : ['name', old('name')];

        return ! is_string($organizationId) || ! is_string($value) || $value === '' ? null
            : self::TYPES[$type]::withoutTenant()->where('period_id', $period->id)->where('organization_id', $organizationId)
                ->where($column, $type === 'offerings' ? $value : TrainingEquipment::normalizeName($value))->first();
    }

    /** Dòng chờ kế tiếp theo thứ tự danh sách; hết thì quay lại đầu. */
    private function nextToConfirm(string $type, TrainingOffering|TrainingEquipment $record, User $user): TrainingOffering|TrainingEquipment|null
    {
        return $this->visible($type)->where('period_id', $record->period_id)->where('status', TrainingDataStatus::Pending)->whereKeyNot($record->id)
            ->where(fn ($q) => $q->whereNull('entered_by')->orWhere('entered_by', '!=', $user->id))
            ->orderByRaw('(created_at, id) > (?, ?) DESC', [$record->getRawOriginal('created_at'), $record->id])->orderBy('created_at')->orderBy('id')->first();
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

    private function province(): bool
    {
        return AreaScope::allOrganizations(request()->user()) || request()->user()->can('training_data.view');
    }

    private function visible(string $type): Builder
    {
        return $this->province() ? self::TYPES[$type]::withoutTenant() : self::TYPES[$type]::where('organization_id', $this->organizationId());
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
