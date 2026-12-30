<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\PermissionEnum;
use App\Enums\QualificationLevel;
use App\Enums\ReportingPeriodStatus;
use App\Enums\SocialInsurance;
use App\Http\Controllers\Controller;
use App\Models\AcademicMajor;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Services\LaborProfileWriter;
use App\Services\SensitiveLaborDataReader;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Models\JobCategory;

/** Hồ sơ biến mất khỏi đây ngay khi người lao động rút đồng ý hoặc đồng ý hết hạn. */
class LaborProfileController extends Controller
{
    private const WARD_MESSAGES = ['ward_code.required' => 'Chọn xã thuộc địa bàn của bạn.', 'ward_code.in' => 'Xã này không thuộc địa bàn của bạn.'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::enum(EmploymentStatus::class)],
        ]);
        $org   = $this->consentOrganizationId();
        $query = $this->area()->limitLaborProfiles(LaborProfile::query())
            ->when($filters['period'] ?? null, fn ($q, $id) => $q->where('period_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('employment_status', $status));

        $profiles = (clone $query)->visibleTo($org)->with(['person.identifiers', 'period'])
            ->orderBy('created_at')->orderBy('id')->paginate(20)->withQueryString();

        return view('backend.labor-profiles.index', [
            'profiles'    => $profiles,
            'hiddenCount' => (clone $query)->whereHas('person.consents', fn ($q) => $q->when($org, fn ($c) => $c->where('organization_id', $org)))->count() - $profiles->total(),
            'periods'     => ReportingPeriod::orderByDesc('starts_on')->get(['id', 'code']),
            'filters'     => $filters,
            'mayManage'   => $this->holds($request, PermissionEnum::LABOR_MANAGE),
        ]);
    }

    public function show(Request $request, string $profile): Response
    {
        $profile = $this->find($profile);
        DB::transaction(fn () => ActivityLogger::record('privacy', 'labor_profile.viewed', $profile, ['actor_id' => $request->user()->id]));

        return $this->page($request, $profile);
    }

    public function reveal(Request $request, string $profile, SensitiveLaborDataReader $reader): Response|RedirectResponse
    {
        $profile = $this->find($profile);

        try {
            $data = $reader->read($profile, $request->user(), (string) $request->string('reason'), $this->consentOrganizationId());
        } catch (DomainException $e) {
            return redirect()->route('backend.labor-profiles.show', $profile)->withErrors($e->getMessage());
        }

        return $this->page($request, $profile, $data);
    }

    public function create(): View
    {
        return $this->form(new LaborProfile);
    }

    public function store(Request $request, LaborProfileWriter $writer): RedirectResponse
    {
        $data = $request->validate(['national_id' => ['required', 'digits:12'], 'period_id' => ['required', 'uuid', 'exists:reporting_periods,id']] + $this->rules(),
            ['national_id.digits' => 'Số định danh cá nhân phải gồm đúng 12 chữ số.'] + self::WARD_MESSAGES);

        return $this->save($request, function () use ($request, $writer, $data) {
            $person = $writer->findPerson($data['national_id'], $this->consentOrganizationId());
            if (LaborProfile::where('person_id', $person->id)->where('period_id', $data['period_id'])->exists()) {
                throw new DomainException('Người này đã có hồ sơ trong kỳ. Hãy mở hồ sơ đó để sửa; nếu không thấy thì hồ sơ thuộc xã khác.');
            }

            return $writer->save(
                new LaborProfile(['person_id' => $person->id, 'period_id' => $data['period_id']]),
                $this->attributes($data), $this->consentOrganizationId(), $request->user(),
            );
        });
    }

    public function edit(string $profile): View
    {
        $profile = $this->find($profile);
        abort_unless($profile->period->status === ReportingPeriodStatus::Draft, 403, 'Kỳ báo cáo không còn ở trạng thái nháp.');

        return $this->form($profile);
    }

    public function update(Request $request, string $profile, LaborProfileWriter $writer): RedirectResponse
    {
        $profile = $this->find($profile);
        $data    = $request->validate($this->rules(), self::WARD_MESSAGES);

        return $this->save($request, fn () => $writer->save($profile, $this->attributes($data), $this->consentOrganizationId(), $request->user()));
    }

    private function form(LaborProfile $profile): View
    {
        return view('backend.labor-profiles.form', [
            'profile' => $profile,
            'periods' => ReportingPeriod::where('status', ReportingPeriodStatus::Draft)->orderByDesc('starts_on')->get(['id', 'code', 'name']),
            'jobs'    => JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
            // Danh mục có hơn 4.000 ngành nên form tìm từ xa; ở đây chỉ nạp ngành đang chọn.
            'majors'  => AcademicMajor::whereKey(array_filter([
                old('academic_major_id', $profile->exists ? $profile->academic_major_id : null),
                old('training_major_id', $profile->exists ? $profile->training_major_id : null),
            ], Str::isUuid(...)))->get()->keyBy('id'),
            // Giữ cả xã đang lưu, kể cả khi xã đó ngoài tỉnh hoặc đã ngừng dùng.
            'wards'   => Ward::when($this->area()->wardCodes !== null, fn ($q) => $q->whereIn('ward_code', $this->area()->wardCodes))->where(fn ($q) => $q->where('province_code', config('reporting.province_code'))->where('is_active', true))
                ->when($profile->exists && $profile->ward_code, fn ($q) => $q->orWhere('ward_code', $profile->ward_code))
                ->orderBy('name')->get(['ward_code', 'name']),
        ]);
    }

    private function save(Request $request, Closure $action): RedirectResponse
    {
        try {
            $profile = $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput($request->except(['national_id', 'is_disabled']));
        }

        return redirect()->route('backend.labor-profiles.show', $profile)->with('success', 'Đã lưu hồ sơ.');
    }

    private function rules(): array
    {
        return [
            'birth_year'             => ['nullable', 'integer', 'min:1900', 'max:' . now()->year],
            'employment_status'      => ['nullable', Rule::enum(EmploymentStatus::class)],
            'formality'              => ['nullable', Rule::enum(EmploymentFormality::class)],
            'job_category_id'        => ['nullable', 'uuid'],
            // Cán bộ xã chỉ ghi được hồ sơ thuộc xã mình phụ trách.
            'ward_code'              => ($codes = $this->area()->wardCodes) === null ? ['nullable', 'digits:5'] : ['required', Rule::in($codes)],
            'is_grassroots_official' => ['nullable', 'boolean'],
            'is_disabled'            => ['nullable', 'in:keep,unknown,0,1'],
            'qualification_level'    => ['nullable', Rule::enum(QualificationLevel::class)],
            'academic_major_id'      => ['nullable', 'uuid'],
            'digital_skill_level'    => ['nullable', Rule::enum(DigitalSkillLevel::class)],
            'social_insurance'       => ['nullable', Rule::enum(SocialInsurance::class)],
            'wants_training'         => ['nullable', 'boolean'],
            'training_major_id'      => ['nullable', 'uuid'],
        ];
    }

    /** Khuyết tật "keep" = không đụng tới: người sửa có thể không có quyền xem giá trị đang lưu. */
    private function attributes(array $data): array
    {
        $attributes = [];
        foreach (['birth_year', 'employment_status', 'formality', 'job_category_id', 'ward_code', 'is_grassroots_official',
            'qualification_level', 'academic_major_id', 'digital_skill_level', 'social_insurance', 'wants_training', 'training_major_id'] as $field) {
            $attributes[$field] = $data[$field] ?? null;
        }

        $disabled = $data['is_disabled'] ?? 'keep';
        if ($disabled !== 'keep') {
            $attributes['is_disabled'] = $disabled === 'unknown' ? null : $disabled === '1';
        }

        return $attributes;
    }

    private function holds(Request $request, PermissionEnum $permission): bool
    {
        return $request->user()->hasRole('super-admin') || $request->user()->checkPermissionTo($permission->value);
    }

    /** Trả thẳng dữ liệu nhạy cảm trong phản hồi, không đi qua session, và cấm trình duyệt lưu lại. */
    private function page(Request $request, LaborProfile $profile, ?array $sensitive = null): Response
    {
        return response()->view('backend.labor-profiles.show', [
            'profile'   => $profile,
            'showsId'   => $profile->person->allows(DataCategory::NationalId, ConsentPurpose::LaborStatistics, $this->consentOrganizationId()),
            'mayReveal' => $this->holds($request, PermissionEnum::LABOR_SENSITIVE_VIEW),
            'mayManage' => $this->holds($request, PermissionEnum::LABOR_MANAGE) && $profile->period->status === ReportingPeriodStatus::Draft,
            'sensitive' => $sensitive,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function find(string $id): LaborProfile
    {
        return $this->area()->limitLaborProfiles(LaborProfile::visibleTo($this->consentOrganizationId()))->with(['person.identifiers', 'period', 'jobCategory', 'ward', 'academicMajor', 'trainingMajor'])->findOrFail($id);
    }

    private function area(): AreaScope
    {
        return AreaScope::for(request()->user()); // không giữ lại: controller có thể phục vụ nhiều người dùng
    }

    /** Tổ chức mà người lao động phải đã đồng ý; null (super-admin) = bất kỳ tổ chức nào. */
    private function consentOrganizationId(): ?string
    {
        if (AreaScope::allOrganizations(request()->user())) {
            return null;
        }
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }
}
