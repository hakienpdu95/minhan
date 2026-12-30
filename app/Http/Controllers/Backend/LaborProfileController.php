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
use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\Ward;
use App\Rules\ProvinceOfWard;
use App\Services\LaborProfileOverview;
use App\Services\LaborProfileWriter;
use App\Services\SensitiveLaborDataReader;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\CurrentPeriod;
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
use Modules\ActivityLog\Models\ActivityLog;
use Modules\RoleProfile\Models\JobCategory;

/** Hồ sơ biến mất khỏi đây ngay khi người lao động rút đồng ý hoặc đồng ý hết hạn. */
class LaborProfileController extends Controller
{
    use ListsRecords;

    private const WARD_MESSAGES = ['ward_code.required' => 'Chọn xã thuộc địa bàn của bạn.', 'ward_code.in' => 'Xã này không thuộc địa bàn của bạn.'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::enum(EmploymentStatus::class)],
        ]);
        $period = CurrentPeriod::get();
        $org    = $this->consentOrganizationId();
        $query = $this->area()->limitLaborProfiles(LaborProfile::query())
            ->where('period_id', $period?->id)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('employment_status', $status));

        $profiles = $this->sorted((clone $query)->visibleTo($org)->with('person')
            ->when($this->term(), fn ($q, $term) => $q->whereHas('person', fn ($p) => $p->where('full_name', 'like', $term))),
            ['name' => Person::select('full_name')->whereColumn('persons.id', 'labor_profiles.person_id'), 'birth' => 'birth_year', 'status' => 'employment_status'])
            ->orderBy('created_at')->orderBy('id')->paginate($this->perPage())->withQueryString();

        return view('backend.labor-profiles.index', [
            'profiles'    => $profiles,
            'hiddenCount' => (clone $query)->whereHas('person.consents', fn ($q) => $q->when($org, fn ($c) => $c->where('organization_id', $org)))->count() - (clone $query)->visibleTo($org)->count(),
            'period'      => $period,
            'filters'     => $filters,
            'mayManage'   => $period?->status === ReportingPeriodStatus::Draft && $this->holds($request, PermissionEnum::LABOR_MANAGE),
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

    /** Có ?consent= thì nhập cho đúng người trong phiếu đồng ý đó, không phải gõ lại số định danh. */
    public function create(Request $request): View|RedirectResponse
    {
        $id      = $request->validate(['consent' => ['nullable', 'uuid']])['consent'] ?? null;
        $consent = $id ? $this->consent($id) : null;
        $done    = $consent ? $this->area()->limitLaborProfiles(LaborProfile::where('person_id', $consent->person_id)->where('period_id', CurrentPeriod::get()?->id))->value('id') : null;

        return $done ? redirect()->route('backend.labor-profiles.show', $done) : $this->form(new LaborProfile, $consent);
    }

    public function store(Request $request, LaborProfileWriter $writer): RedirectResponse
    {
        $data = $request->validate(['consent_id' => ['nullable', 'uuid'], 'national_id' => ['required_without:consent_id', 'nullable', 'digits:12'], 'period_id' => ['required', 'uuid', 'exists:reporting_periods,id']] + $this->rules(),
            ['national_id.required_without' => 'Nhập số định danh cá nhân.', 'national_id.digits' => 'Số định danh cá nhân phải gồm đúng 12 chữ số.'] + self::WARD_MESSAGES);

        return $this->save($request, function () use ($request, $writer, $data) {
            $person = isset($data['consent_id']) ? $this->consent($data['consent_id'])->person : $writer->findPerson($data['national_id'], $this->consentOrganizationId());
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
        abort_unless($profile->period->status === ReportingPeriodStatus::Draft, 403, 'Kỳ báo cáo không còn nhận số liệu.');

        DB::transaction(fn () => ActivityLogger::record('privacy', 'labor_profile.viewed', $profile, ['actor_id' => request()->user()->id]));

        return $this->form($profile);
    }

    public function update(Request $request, string $profile, LaborProfileWriter $writer): RedirectResponse
    {
        $profile = $this->find($profile);
        $data    = $request->validate($this->rules(), self::WARD_MESSAGES);

        return $this->save($request, fn () => $writer->save($profile, $this->attributes($data), $this->consentOrganizationId(), $request->user()));
    }

    private function consent(string $id): Consent
    {
        return Consent::onPaperFor(request()->user())->covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics)->with(['person.identifiers', 'scopes'])->findOrFail($id);
    }

    private function form(LaborProfile $profile, ?Consent $consent = null): View
    {
        if ($profile->exists) {
            CurrentPeriod::remember($profile->period_id);
        }

        return view('backend.labor-profiles.form', [
            'profile' => $profile,
            'overview' => $profile->exists ? new LaborProfileOverview($profile, request()->user(), $this->consentOrganizationId()) : null,
            'period'  => CurrentPeriod::get(),
            'consent' => $consent,
            'jobs'    => JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
            // Danh mục có hơn 4.000 ngành nên form tìm từ xa; ở đây chỉ nạp ngành đang chọn.
            'majors'  => AcademicMajor::whereKey(array_filter([
                old('academic_major_id', $profile->exists ? $profile->academic_major_id : null),
                old('training_major_id', $profile->exists ? $profile->training_major_id : null),
            ], Str::isUuid(...)))->get()->keyBy('id'),
            'onlyWards'    => $only = $this->area()->wardCodes,
            'homeProvince' => $profile->exists && $profile->ward ? $profile->ward->province_code
                : ($only ? Ward::whereIn('ward_code', $only)->orderBy('ward_code')->value('province_code') : config('reporting.province_code')),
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
            'province_code'          => ['nullable', 'digits:2', new ProvinceOfWard],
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
        CurrentPeriod::remember($profile->period_id);
        [$org, $allows] = [$this->consentOrganizationId(), fn (DataCategory $category) => $profile->person->allows($category, ConsentPurpose::LaborStatistics, $this->consentOrganizationId())];
        $logs = ActivityLog::forSubject($profile)->whereIn('action', ['labor_profile.created', 'labor_profile.updated'])->with('causer')->latest('id')->get();

        return response()->view('backend.labor-profiles.show', [
            'profile'   => $profile,
            'overview'  => new LaborProfileOverview($profile, $request->user(), $org),
            'consent'   => $profile->person->consents()->covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics, $org)->latest('granted_at')->first(),
            'mayOpenConsent'   => $profile->person->user_id === null && $request->user()->can('consent.record'),
            'created'   => $logs->firstWhere('action', 'labor_profile.created'),
            'updated'   => $logs->firstWhere('action', 'labor_profile.updated'),
            'showsId'   => $allows(DataCategory::NationalId),
            'sensitiveAllowed' => $allows(DataCategory::Ethnicity) || $allows(DataCategory::Disability),
            'mayReveal' => $this->holds($request, PermissionEnum::LABOR_SENSITIVE_VIEW),
            'mayManage' => $this->holds($request, PermissionEnum::LABOR_MANAGE) && $profile->period->status === ReportingPeriodStatus::Draft,
            'sensitive' => $sensitive,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function find(string $id): LaborProfile
    {
        return $this->area()->limitLaborProfiles(LaborProfile::visibleTo($this->consentOrganizationId()))->with(['person.identifiers', 'period', 'jobCategory', 'ward.province', 'academicMajor', 'trainingMajor', 'source'])->findOrFail($id);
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
