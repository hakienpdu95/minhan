<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\LaborProfileStatus;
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
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Rules\ProvinceOfWard;
use App\Services\LaborProfileCarrier;
use App\Services\LaborProfileCheck;
use App\Services\LaborProfileConfirmer;
use App\Services\LaborProfileOverview;
use App\Services\LaborProfileWriter;
use App\Services\SensitiveLaborDataReader;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use App\Support\ConfirmationTally;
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

    public function index(Request $request, LaborProfileCarrier $carrier): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::enum(EmploymentStatus::class)],
            'confirmation' => ['nullable', Rule::enum(LaborProfileStatus::class)],
        ]);
        $period = CurrentPeriod::get();
        $org    = $this->consentOrganizationId();
        $query = $this->area()->limitLaborProfiles(LaborProfile::query())
            ->where('period_id', $period?->id)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('employment_status', $status))
            ->when($filters['confirmation'] ?? null, fn ($q, $status) => $q->where('labor_profiles.status', $status));
        $mine      = fn () => $this->area()->limitLaborProfiles(LaborProfile::visibleTo($org))->where('period_id', $period?->id);
        // Từng ký với đơn vị này, kể cả đã rút. Đi từ phiếu của đơn vị, không duyệt hồ sơ của mọi đơn vị.
        $signed    = fn ($q) => $org === null ? $q->whereHas('person.consents') : $q->whereIn('labor_profiles.person_id', Consent::where('organization_id', $org)->select('person_id'));
        $open      = $period?->status === ReportingPeriodStatus::Draft;
        $mayManage = $open && $this->holds($request, PermissionEnum::LABOR_MANAGE);
        $from      = $mayManage ? $carrier->sourceOf($period, $request->user(), $org) : null;

        $profiles = $this->sorted((clone $query)->visibleTo($org)->with('person')
            ->when($this->term(), fn ($q, $term) => $q->whereHas('person', fn ($p) => $p->where('full_name', 'like', $term))),
            ['name' => Person::select('full_name')->whereColumn('persons.id', 'labor_profiles.person_id'), 'birth' => 'birth_year', 'status' => 'employment_status'])
            ->orderBy('created_at')->orderBy('id')->paginate($this->perPage())->withQueryString();

        return view('backend.labor-profiles.index', [
            'profiles'    => $profiles,
            'hiddenCount' => $signed(clone $query)->count() - (clone $query)->visibleTo($org)->count(),
            'period'      => $period,
            'filters'     => $filters,
            'mayManage'   => $mayManage,
            'tally'       => $period ? ConfirmationTally::of($mine(), $period) : null,
            'carry'       => $from ? ['from' => $from->name, 'count' => $carrier->countFor($period, $from, $request->user(), $org)] : null,
            // Đơn vị còn hồ sơ chờ xác nhận mà không phải do chính người này nhập.
            'units'       => $open && $this->holds($request, PermissionEnum::LABOR_CONFIRM)
                ? Ward::whereIn('ward_code', $mine()->where('labor_profiles.status', LaborProfileStatus::Pending)
                    ->where(fn ($q) => $q->whereNull('entered_by')->orWhere('entered_by', '!=', $request->user()->id))->select('ward_code'))->orderBy('name')->get(['ward_code', 'name']) : collect(),
        ]);
    }

    public function confirm(Request $request, string $profile, LaborProfileConfirmer $confirmer): RedirectResponse
    {
        $profile = $this->find($profile);

        try {
            $confirmer->confirm($profile, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('backend.labor-profiles.show', $profile)->with('success', 'Đã xác nhận hồ sơ.');
    }

    /** Xác nhận cả đơn vị: chỉ hồ sơ đủ thông tin và không có gì bất thường. */
    public function confirmMany(Request $request, LaborProfileConfirmer $confirmer): RedirectResponse
    {
        $data   = $request->validate(['period_id' => ['required', 'uuid'], 'unit' => ['required', 'digits:5']], ['unit.*' => 'Chọn đơn vị cần xác nhận.']);
        $period = ReportingPeriod::findOrFail($data['period_id']);

        try {
            $done = $confirmer->confirmMany($period, $this->area()->limitLaborProfiles(LaborProfile::visibleTo($this->consentOrganizationId()))->where('ward_code', $data['unit']), $request->user(),
                ($this->consentOrganizationId() ?? 'moi-don-vi') . ":{$data['unit']}");
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }
        $skipped = array_filter([
            $done['incomplete'] ? "{$done['incomplete']} hồ sơ thiếu thông tin" : null, $done['unusual'] ? "{$done['unusual']} hồ sơ có điểm bất thường" : null,
            $done['own'] ? "{$done['own']} hồ sơ do chính bạn nhập" : null, $done['left'] ? "{$done['left']} hồ sơ chờ lượt sau" : null,
        ]);

        return redirect()->route('backend.labor-profiles.index', ['period' => $period->id] + ($skipped ? ['confirmation' => LaborProfileStatus::Pending->value] : []))
            ->with('success', "Đã xác nhận {$done['confirmed']} hồ sơ." . ($skipped ? ' Chưa xác nhận: ' . implode(', ', $skipped) . '.' : ''));
    }

    public function carry(Request $request, LaborProfileCarrier $carrier): RedirectResponse
    {
        $period = ReportingPeriod::findOrFail($request->validate(['period_id' => ['required', 'uuid']])['period_id']);

        try {
            $done = $carrier->carry($period, $request->user(), $this->consentOrganizationId());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('backend.labor-profiles.index', ['period' => $period->id])->with('success', $done['carried'] + $done['failed'] === 0 ? 'Không còn hồ sơ nào để chép: ai có hồ sơ kỳ trước đều đã có trong kỳ này.'
            : "Đã chép {$done['carried']} hồ sơ từ {$done['from']}, tất cả chờ xác nhận. Phải hỏi lại số năm làm nghề." . ($done['failed'] ? " {$done['failed']} hồ sơ không chép được, cần nhập tay." : '') . ($done['left'] ? " Còn {$done['left']} hồ sơ, bấm chép lần nữa." : ''));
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

        return view('backend.labor-profiles.form', $this->formData($profile, $consent));
    }

    private function formData(LaborProfile $profile, ?Consent $consent = null): array
    {
        return [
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
        ];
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
            'gender'                 => ['nullable', Rule::enum(Gender::class)],
            'trade_experience_years' => ['nullable', 'integer', 'min:0', 'max:70'],
            'is_skilled_uncertified' => ['nullable', 'boolean'],
        ];
    }

    /** Khuyết tật "keep" = không đụng tới: người sửa có thể không có quyền xem giá trị đang lưu. */
    private function attributes(array $data): array
    {
        $attributes = [];
        foreach (['birth_year', 'employment_status', 'formality', 'job_category_id', 'ward_code', 'is_grassroots_official',
            'qualification_level', 'academic_major_id', 'digital_skill_level', 'social_insurance', 'wants_training', 'training_major_id',
            'gender', 'trade_experience_years', 'is_skilled_uncertified'] as $field) {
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
        $check   = app(LaborProfileCheck::class);
        $pending = $profile->status === LaborProfileStatus::Pending && $profile->period->status === ReportingPeriodStatus::Draft;
        $logs = ActivityLog::forSubject($profile)->whereIn('action', ['labor_profile.created', 'labor_profile.updated'])->with('causer')->latest('id')->get();

        $manages = $this->holds($request, PermissionEnum::LABOR_MANAGE) && $profile->period->status === ReportingPeriodStatus::Draft;

        return response()->view('backend.labor-profiles.show', [
            ...($manages ? $this->formData($profile) : ['profile' => $profile, 'overview' => new LaborProfileOverview($profile, $request->user(), $org)]),
            'consent'   => $profile->person->consents()->covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics, $org)->latest('granted_at')->first(),
            'mayOpenConsent'   => $request->user()->can('consent.record'),
            'blockers'  => array_map(fn (string $field) => LaborProfileOverview::label($field, $profile), $check->missing($profile)),
            'warnings'  => $check->warnings($profile, $profile->period),
            'mayConfirm' => $pending && $this->holds($request, PermissionEnum::LABOR_CONFIRM) && $profile->entered_by !== $request->user()->id,
            'ownEntry'  => $pending && $this->holds($request, PermissionEnum::LABOR_CONFIRM) && $profile->entered_by === $request->user()->id,
            'created'   => $logs->firstWhere('action', 'labor_profile.created'),
            'updated'   => $logs->firstWhere('action', 'labor_profile.updated'),
            'showsId'   => $allows(DataCategory::NationalId),
            'sensitiveAllowed' => $allows(DataCategory::Ethnicity) || $allows(DataCategory::Disability),
            'mayReveal' => $this->holds($request, PermissionEnum::LABOR_SENSITIVE_VIEW),
            'mayManage' => $manages,
            'sensitive' => $sensitive,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function find(string $id): LaborProfile
    {
        return $this->area()->limitLaborProfiles(LaborProfile::visibleTo($this->consentOrganizationId()))->with(['person.identifiers', 'period', 'jobCategory', 'ward.province', 'academicMajor', 'trainingMajor', 'source', 'confirmer:id,name'])->findOrFail($id);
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
