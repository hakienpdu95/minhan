<?php

namespace App\Console\Commands;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\RoleEnum;
use App\Enums\SocialInsurance;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Membership;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Services\PersonMerger;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\RealDataGate;
use App\Support\SampleFramework;
use App\Support\SamplePeriods;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Appraisal\Actions\CompleteAppraisalFormAction;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Actions\StoreAppraisalCriterionResultAction;
use Modules\Appraisal\Actions\SubmitAppraisalFormAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\EvidenceSuggestionImporter;
use Modules\CompetencyFramework\Services\FrameworkImporter;
use Modules\Evidence\Actions\UploadEvidenceFileAction;
use Modules\Evidence\Actions\VerifyEvidenceAction;
use Modules\Evidence\Actions\WithdrawEvidenceAction;
use Modules\Evidence\Data\UploadEvidenceFileData;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\GapAnalysis\Actions\RunGapAnalysisAction;
use Modules\Organization\Enums\MemberRole;
use Modules\Organization\Models\OrganizationSetting;
use Modules\Organization\Services\MembershipSyncService;
use Modules\RoleProfile\Actions\UpdateRoleProfileAction;
use Modules\RoleProfile\Data\UpdateRoleProfileData;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RulesEngine\Database\Seeders\RulesEngineDatabaseSeeder;

/**
 * 17 người giả lập ở 2 đơn vị, mỗi người một tình huống của Bản sao số (docs/dac-ta-dot-a.md mục 6). Chạy trên bản sao khung lõi mang tiền tố
 * MAU-, vì KNL-LOI còn chờ người duyệt. Mọi kết quả đi qua đúng các thao tác mà màn hình gọi, không ghi thẳng vào bảng Bản sao số.
 */
class SeedCoreTwin extends Command
{
    public const ENTERPRISE = 'mau-loi-doanh-nghiep';

    public const AGENCY = 'mau-loi-co-quan';

    public const FRAMEWORK = FrameworkImporter::SAMPLE_PREFIX . 'KNL-LOI';

    private const WAREHOUSE = 'MAU-LOI-VT-01';

    private const DATA = 'MAU-LOI-VT-02';

    private const HEAD = 'MAU-LOI-VT-03';

    private const PROOF = 'PHIEU-MAU-BAN-SAO-SO';

    private const PERIOD = 'MOCK-2027';

    /** mã => [vị trí, đơn vị, có tài khoản, có hồ sơ lao động] */
    private const PEOPLE = [
        'P01' => [self::WAREHOUSE, self::ENTERPRISE, true, true], 'P02' => [self::WAREHOUSE, self::ENTERPRISE, true, true],
        'P03' => [self::DATA, self::ENTERPRISE, true, true], 'P04' => [self::HEAD, self::ENTERPRISE, true, true],
        'P05' => [self::WAREHOUSE, self::ENTERPRISE, false, true], 'P06' => [self::WAREHOUSE, self::ENTERPRISE, false, true],
        'P07' => [self::WAREHOUSE, self::ENTERPRISE, false, true], 'P08' => [self::WAREHOUSE, self::ENTERPRISE, false, true],
        'P09' => [self::WAREHOUSE, self::AGENCY, false, true], 'P10' => [self::DATA, self::AGENCY, false, true],
        'P11' => [self::HEAD, self::ENTERPRISE, true, false], 'P12' => [self::HEAD, self::ENTERPRISE, true, false],
        'P13' => [self::DATA, self::ENTERPRISE, true, true], 'P14' => [self::DATA, self::ENTERPRISE, true, true],
        'P15' => [self::DATA, self::ENTERPRISE, true, true], 'P16' => [self::WAREHOUSE, self::ENTERPRISE, true, true],
        'P17' => [self::WAREHOUSE, self::ENTERPRISE, true, true],
    ];

    /** Minh chứng mẫu: người => [năng lực, tên, mô tả]. */
    public const EVIDENCES = [
        'P01' => ['LOI-01', 'Bảng theo dõi xuất nhập kho trên bảng tính, tháng 11/2026',
            'Tự lập bảng tính theo dõi xuất, nhập, tồn của kho trong một tháng, có công thức cộng dồn và báo khi hàng dưới mức tối thiểu. Đã đối chiếu với số kiểm kê cuối tháng trước khi gửi bộ phận kế toán.'],
        'P06' => ['LOI-05', 'Sổ ghi nguy cơ và sự cố an toàn tại kho, quý 4/2026',
            'Ghi 12 nguy cơ thấy được khi làm việc tại kho và cách đã xử lý, trong đó có 2 tình huống suýt xảy ra tai nạn khi xe nâng lùi. Cho thấy người ghi tự nhận ra nguy cơ và phòng ngừa, không chờ nhắc.'],
        'P15' => ['LOI-06', 'Bảng tổng hợp dữ liệu nhập liệu theo mẫu, tháng 10/2026',
            'Nhập và tổng hợp số liệu theo mẫu của phòng, kèm danh sách các dòng trùng, thiếu hoặc vô lý đã phát hiện và cách sửa.'],
        'P16' => ['LOI-02', 'Biên bản thống nhất giao nhận giữa kho và vận chuyển',
            'Ghi lại buổi làm việc do người nộp chủ trì: ai làm phần nào, khi nào xong, bàn giao ra sao, và cách giải quyết việc hai bên lệch giờ nhận hàng.'],
    ];

    private const STAFF = ['quan-ly-1' => 'Quản lý mẫu 1', 'quan-ly-2' => 'Quản lý mẫu 2', 'chuyen-gia' => 'Chuyên gia mẫu'];

    protected $signature = 'sample:core-twin {--remove : Gỡ toàn bộ dữ liệu mẫu này}';

    protected $description = 'Nạp hoặc gỡ 17 người giả lập với đủ tình huống của Bản sao số, trên bản mẫu của khung lõi';

    /** @var array<string, Organization> */
    private array $organizations = [];

    /** @var array<string, User> */
    private array $staff = [];

    /** @var array<string, array<string, RoleProfile>> đơn vị => vị trí => hồ sơ */
    private array $profiles = [];

    /** Tên đợt theo mã dùng trong file này. */
    public const CYCLES = ['T0' => 'Đợt mẫu lần 1', 'T1' => 'Đợt mẫu lần 2'];

    /** @var array<string, array<string, AppraisalCycle>> đơn vị => T0, T1 => đợt */
    private array $cycles = [];

    /** @var array<string, array{competency: string, levels: array<int, string>}> mã Bộ chuẩn => tiêu chí theo mức */
    private array $standards = [];

    private CompetencyFramework $framework;

    public static function email(string $key): string
    {
        return 'mau-' . strtolower($key) . '@demo.test';
    }

    public static function nationalId(string $key): string
    {
        return RealDataGate::SYNTHETIC_PREFIX . '7' . sprintf('%07d', (int) substr($key, 1));
    }

    public function handle(FrameworkImporter $importer, EvidenceSuggestionImporter $suggestions): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }

        $team = getPermissionsTeamId();
        try {
            return $this->option('remove') ? SamplePeriods::unlocked(fn () => DB::transaction(fn () => $this->remove())) : DB::transaction(fn () => $this->seed($importer, $suggestions));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            setPermissionsTeamId($team);
        }
    }

    private function seed(FrameworkImporter $importer, EvidenceSuggestionImporter $suggestions): int
    {
        if (Organization::where('slug', self::ENTERPRISE)->exists()) {
            $this->info('✓ Dữ liệu mẫu đã có.');

            return self::SUCCESS;
        }

        $this->seedFramework($importer, $suggestions);
        $this->seedOrganizations();
        $people = $this->seedPeople();
        $this->seedResults($people);
        $this->info('✓ 17 người giả lập ở 2 đơn vị mẫu, khung ' . self::FRAMEWORK . '. Tài khoản: ' . self::email('quan-ly-1') . ', ' . self::email('chuyen-gia') . ', ' . self::email('P01') . '…');

        return self::SUCCESS;
    }

    private function seedFramework(FrameworkImporter $importer, EvidenceSuggestionImporter $suggestions): void
    {
        [$document] = ImportCoreFramework::documents(FrameworkImporter::SAMPLE_PREFIX);
        $document['framework'] = ['code' => self::FRAMEWORK, 'name' => 'Khung năng lực lõi (dữ liệu mẫu)', 'legal_basis' => 'Dữ liệu mẫu, không có giá trị ban hành', 'effective_from' => today()->subDays(90)->format('Y-m-d')] + $document['framework'];

        $this->framework = SampleFramework::publish($importer, $document, function (CompetencyFramework $framework) use ($suggestions) {
            $framework->update(['scoring_rule_version_id' => RulesEngineDatabaseSeeder::assessorsOnlyVersionId()]);
            $suggestions->import($framework, ImportCoreFramework::suggestionFile(), FrameworkImporter::SAMPLE_PREFIX);
        });
        foreach ($this->framework->competencyVersions()->with(['competency', 'proficiencyLevels.criteria'])->get() as $version) {
            $this->standards[$version->competency->code] = ['competency' => $version->competency_id,
                'levels' => $version->proficiencyLevels->mapWithKeys(fn ($level) => [$level->level_value => $level->criteria->firstOrFail()->id])->all()];
        }
    }

    private function seedOrganizations(): void
    {
        [, $positions] = ImportCoreFramework::documents(FrameworkImporter::SAMPLE_PREFIX);
        foreach ([self::ENTERPRISE => ['Doanh nghiệp mẫu (khung lõi)', 'enterprise', EvidenceSubmissionPolicy::STAFF], self::AGENCY => ['Cơ quan mẫu (khung lõi)', 'authority', EvidenceSubmissionPolicy::OWNER]] as $slug => [$name, $type, $policy]) {
            $organization = $this->organizations[$slug] = Organization::create(['name' => $name, 'slug' => $slug, 'status' => 'active', 'org_type' => $type])->markSynthetic();
            OrganizationSetting::create(['organization_id' => $organization->id, 'key' => EvidenceSubmissionPolicy::SETTING, 'value' => $policy, 'type' => 'string']);
            foreach ($positions as $row) {
                $profile = ImportCoreFramework::position($organization, ['name' => "{$row['name']} (dữ liệu mẫu)"] + $row, self::FRAMEWORK)->roleProfiles()->firstOrFail();
                app(UpdateRoleProfileAction::class)->handle($profile, new UpdateRoleProfileData(today()->subDays(90)->format('Y-m-d'), null, 'Dữ liệu mẫu.', RoleProfileStatus::Active));
                $this->profiles[$slug][$row['code']] = $profile->fresh();
            }
            foreach (['T0' => [-60, -31], 'T1' => [-30, 30]] as $key => [$from, $to]) {
                $this->cycles[$slug][$key] = AppraisalCycle::create(['organization_id' => $organization->id, 'name' => self::CYCLES[$key], 'start_date' => today()->addDays($from), 'end_date' => today()->addDays($to), 'status' => 'planning']);
            }
        }

        // Quản lý kiêm tiếp nhận minh chứng: vai trò Người đánh giá là vai trò được nộp thay.
        foreach (['quan-ly-1' => [self::ENTERPRISE, [RoleEnum::OrgManager, RoleEnum::Assessor]], 'quan-ly-2' => [self::AGENCY, [RoleEnum::OrgManager, RoleEnum::Assessor]], 'chuyen-gia' => [self::ENTERPRISE, [RoleEnum::Assessor]]] as $key => [$slug, $roles]) {
            $this->staff[$key] = $this->account($key, self::STAFF[$key], $slug, $roles, $key === 'chuyen-gia' ? MemberRole::Member : MemberRole::Manager);
        }
    }

    private function account(string $key, string $name, string $slug, array $roles, MemberRole $rank = MemberRole::Member, ?string $positionId = null): User
    {
        $organization = $this->organizations[$slug];
        $user = User::create(['name' => $name, 'email' => self::email($key), 'password' => Hash::make('password'), 'organization_id' => $organization->id, 'email_verified_at' => now()]);
        app(MembershipSyncService::class)->ensurePerson($user)->markSynthetic();
        $this->join($user, $organization, $rank, $roles, $positionId);

        return $user->fresh();
    }

    /** Đặt vai trò sau khi vào đơn vị, như màn hình Tài khoản: join() đổi vai trò Cá nhân thành Quản lý tổ chức. */
    private function join(User $user, Organization $organization, MemberRole $rank, array $roles, ?string $positionId): void
    {
        app(MembershipSyncService::class)->join($user, $organization, $rank, ['position_id' => $positionId]);
        setPermissionsTeamId($organization->id);
        $user->unsetRelation('roles')->syncRoles(array_map(fn (RoleEnum $role) => $role->value, $roles));
    }

    /** @return array<string, Person> */
    private function seedPeople(): array
    {
        $period    = ReportingPeriod::where('code', self::PERIOD)->first() ?? throw new DomainException('Chưa có kỳ giả lập. Chạy LaborMockSeeder trước.');
        $confirmer = User::where('email', 'regulator@demo.test')->first();
        $reusable  = $this->reusableWorkers($period);
        $people    = [];
        foreach (self::PEOPLE as $key => [$position, $slug, $hasAccount, $hasProfile]) {
            $organization = $this->organizations[$slug];
            $positionId   = $this->profiles[$slug][$position]->job_position_id;
            $reused       = ! $hasAccount && $position === self::WAREHOUSE ? $reusable->shift() : null;
            $name         = "Người mẫu {$key}";
            $person       = match (true) {
                $reused !== null => $reused,
                $hasAccount      => $this->account($key, $name, $slug, [RoleEnum::Individual], positionId: $positionId)->person,
                default          => Person::create(['full_name' => $name])->markSynthetic(),
            };
            $hasAccount || app(MembershipSyncService::class)->joinWithoutAccount($person, $organization, self::PROOF, $this->staff['quan-ly-1'], $positionId);

            if ($hasProfile && ! $reused) {
                // P15 có hai dòng: hồ sơ lao động và số định danh ở dòng chính, tài khoản và minh chứng cũ ở dòng sẽ bị gộp.
                $owner = $key === 'P15' ? Person::create(['full_name' => $name])->markSynthetic() : $person;
                $this->laborProfile($owner, $key, $organization, $period, $position, $confirmer);
                $key === 'P15' && $person = $this->mergedPerson($person, $owner);
            }
            $key === 'P13' || $this->consent($person, $organization);
            $people[$key] = $person->fresh();
        }

        $agency = $this->organizations[self::AGENCY];
        $this->join($people['P12']->user, $agency, MemberRole::Member, [RoleEnum::Individual], $this->profiles[self::AGENCY][self::HEAD]->job_position_id);
        $this->consent($people['P12'], $agency);

        return $people;
    }

    /** Lao động mẫu đang làm nghề kho của sample:pilot-positions, chưa có tài khoản và chưa thuộc đơn vị nào. Không đủ thì tạo người mới. */
    private function reusableWorkers(ReportingPeriod $period): Collection
    {
        return Person::where('is_synthetic', true)->whereNull('user_id')->whereNull('merged_into_person_id')->whereDoesntHave('memberships')
            ->whereHas('consents', fn ($q) => $q->where('proof_reference', SeedPilotPositions::PROOF))
            ->whereHas('laborProfiles', fn ($q) => $q->where('period_id', $period->id)->where('employment_status', EmploymentStatus::Employed)->whereRelation('jobCategory', 'code', '4321'))
            ->orderBy('full_name')->get();
    }

    private function laborProfile(Person $person, string $key, Organization $organization, ReportingPeriod $period, string $position, ?User $confirmer): void
    {
        $number = (int) substr($key, 1);
        Consent::grant($person, $organization, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'mock-v1', self::PROOF);
        PersonIdentifier::register($person, self::nationalId($key));
        $person->update(['gender' => $number % 2 ? Gender::Male : Gender::Female]);
        $code    = [self::WAREHOUSE => '4321', self::DATA => '2529'][$position] ?? null;
        $profile = LaborProfile::create([
            'person_id' => $person->id, 'period_id' => $period->id, 'source_id' => DataSource::where('code', 'MOCK')->valueOrFail('id'),
            'job_category_id' => $code ? JobCategory::where('code', $code)->valueOrFail('id') : null,
            'ward_code' => Ward::where('province_code', config('reporting.province_code'))->where('is_active', true)->orderBy('ward_code')->value('ward_code'),
            'employment_status' => EmploymentStatus::Employed, 'formality' => EmploymentFormality::Formal, 'social_insurance' => SocialInsurance::Compulsory,
            'qualification_level' => 'college', 'birth_year' => 1980 + $number, 'digital_skill_level' => DigitalSkillLevel::cases()[$number % 3],
            'wants_training' => false, 'trade_experience_years' => 3, 'is_skilled_uncertified' => false,
        ]);
        $confirmer && $code && $profile->confirm($confirmer);
    }

    /** Dòng có tài khoản đã nộp một minh chứng rồi rút đồng ý, sau đó được gộp vào dòng giữ số định danh. */
    private function mergedPerson(Person $old, Person $main): Person
    {
        $organization = $this->organizations[self::ENTERPRISE];
        $this->consent($old, $organization);
        $this->evidence('P15', $old, 'LOI-06', 2);
        $this->withdraw($old, $organization);
        app(PersonMerger::class)->merge($old, $main, $this->staff['quan-ly-1'], 'Dữ liệu mẫu', self::PROOF);

        return $main->fresh();
    }

    private function consent(Person $person, Organization $organization): void
    {
        $purpose = ConsentPurpose::CompetencyTwin;
        Consent::grant($person, $organization, $purpose, $purpose->categories(), $purpose->policyVersion(), self::PROOF, recordedBy: $this->staff['quan-ly-1']);
    }

    private function withdraw(Person $person, Organization $organization): void
    {
        $person->consents()->active()->where('organization_id', $organization->id)->where('purpose', ConsentPurpose::CompetencyTwin)->sole()->withdraw($person->user, reference: self::PROOF);
    }

    /** @param array<string, Person> $people */
    private function seedResults(array $people): void
    {
        $level = fn (string $position, array $levels) => array_replace($this->targets($position), $levels);
        $t0    = fn (string $key, array $forms, array $citations = []) => $this->assess($people[$key], $key, 'T0', $forms, $citations);
        $t1    = fn (string $key, array $forms) => $this->assess($people[$key], $key, 'T1', $forms);
        $full  = $this->targets(self::WAREHOUSE);

        $t0('P01', ['self' => $full, 'manager' => $full, 'expert' => $full], ['LOI-01' => $this->evidence('P01', $people['P01'], 'LOI-01', 3)]);

        $t0('P02', ['manager' => $level(self::WAREHOUSE, ['LOI-01' => 2, 'LOI-02' => 2, 'LOI-03' => 2, 'LOI-05' => 2]), 'expert' => $full]);
        $t1('P02', ['manager' => $full, 'expert' => $full]);

        $t0('P03', ['manager' => ['LOI-01' => 2, 'LOI-02' => 1, 'LOI-03' => 1, 'LOI-04' => 1, 'LOI-06' => 2]]);
        $t0('P04', ['expert' => $level(self::HEAD, ['LOI-07' => 3])]);

        $t0('P05', ['manager' => ['LOI-01' => 0] + $full]);
        $t1('P05', ['manager' => ['LOI-01' => 1] + $full]);

        $expiring = $this->evidence('P06', $people['P06'], 'LOI-05', 3);
        $t0('P06', ['manager' => $full], ['LOI-05' => $expiring]);
        $this->verify($expiring->evidence, 'expired', today()->subDay()->format('Y-m-d'));

        $t0('P07', ['manager' => ['LOI-06' => 1] + $full]);
        $t0('P08', ['manager' => ['LOI-03' => null] + $full]);

        $t0('P11', ['self' => array_map(fn () => 5, $this->targets(self::HEAD)), 'manager' => array_map(fn () => 3, $this->targets(self::HEAD))]);

        foreach ([self::ENTERPRISE => 3, self::AGENCY => 4] as $slug => $value) {
            $this->assess($people['P12'], 'P12', 'T0', ['manager' => array_map(fn () => $value, $this->targets(self::HEAD))], [], $slug);
        }
        $t0('P14', ['manager' => $this->targets(self::DATA)]);
        $t0('P15', ['manager' => $this->targets(self::DATA)]);

        $revoked = $this->evidence('P16', $people['P16'], 'LOI-02', 3);
        $t0('P16', ['manager' => $full], ['LOI-02' => $revoked]);
        app(WithdrawEvidenceAction::class)->handle($revoked->evidence->fresh(), $people['P16']->user, 'Dữ liệu mẫu: nộp nhầm');
        $t0('P17', ['self' => $full]);

        foreach (['P01', 'P02', 'P03', 'P04', 'P05', 'P06', 'P07', 'P08', 'P11', 'P12', 'P14', 'P15', 'P16', 'P17'] as $key) {
            $this->gap($people[$key], $key);
        }
        $this->gap($people['P12'], 'P12', self::AGENCY);

        // Rút sau khi đã có kết quả.
        foreach (['P12', 'P14'] as $key) {
            $this->withdraw($people[$key], $this->organizations[self::ENTERPRISE]);
        }
    }

    /** @return array<string, int> mã Bộ chuẩn => mức mục tiêu của vị trí, kể cả năng lực không bắt buộc */
    private function targets(string $position): array
    {
        $codes = array_flip(array_map(fn ($s) => $s['competency'], $this->standards));

        return $this->profiles[self::ENTERPRISE][$position]->competencies()->get()
            ->mapWithKeys(fn ($c) => [substr($codes[$c->competency_id], strlen(FrameworkImporter::SAMPLE_PREFIX)) => $c->target_level])->all();
    }

    /**
     * @param array<string, array<string, int|null>>    $forms     nguồn chấm => mã Bộ chuẩn => mức; 0 là chưa đạt L1, null là chưa đủ dữ liệu
     * @param array<string, EvidenceCriterionMapping> $citations minh chứng quản lý viện dẫn
     */
    private function assess(Person $person, string $key, string $cycle, array $forms, array $citations = [], ?string $slug = null): void
    {
        $slug ??= self::PEOPLE[$key][1];
        $cycle = $this->cycles[$slug][$cycle];
        foreach ($forms as $method => $levels) {
            $assessor = match ($method) {
                'self'    => $person,
                'manager' => $this->staff[$slug === self::ENTERPRISE ? 'quan-ly-1' : 'quan-ly-2']->person,
                'expert'  => $this->staff['chuyen-gia']->person,
            };
            $form = app(StoreAppraisalAssignmentAction::class)->handle($cycle, new StoreAppraisalAssignmentData(
                $person->id, $assessor->id, $this->profiles[$slug][self::PEOPLE[$key][0]]->id, $method, $this->framework->id, $cycle->end_date->format('Y-m-d'),
            ))->form->fresh();
            foreach ($levels as $code => $level) {
                $cited = $method === 'manager' && isset($citations[$code]) ? [$citations[$code]->id] : [];
                app(StoreAppraisalCriterionResultAction::class)->handle($form, new StoreAppraisalCriterionResultData(
                    criterion_id: $this->standards[FrameworkImporter::SAMPLE_PREFIX . $code]['levels'][$level ?: 1], confidence_level: 3, is_insufficient_data: $level === null,
                    mapping_ids: $cited, justification_reason: $cited ? null : 'Dữ liệu mẫu: quan sát trực tiếp.', is_below_first_level: $level === 0,
                ));
            }
            app(SubmitAppraisalFormAction::class)->handle($form->fresh());
            app(CompleteAppraisalFormAction::class)->handle($form->fresh());
        }
    }

    /** Người có tài khoản tự nộp, người không có tài khoản thì quản lý nộp thay. Chuyên gia xác minh và gắn vào tiêu chí. */
    private function evidence(string $key, Person $owner, string $code, int $level): EvidenceCriterionMapping
    {
        $organization = $this->organizations[self::ENTERPRISE];
        setPermissionsTeamId($organization->id);
        $evidence = TenantContext::runForOrganization($organization, fn () => app(UploadEvidenceFileAction::class)->handle($owner, new UploadEvidenceFileData(
            self::EVIDENCES[$key][1], 'log', 'self_declared', [], organization_id: $organization->id, description: self::EVIDENCES[$key][2],
        ), $owner->user ?? $this->staff['quan-ly-1']));
        $evidence->update(['intake_status' => EvidenceIntakeStatus::FormatChecked]); // bản mẫu không kèm tệp nên không có bước quét
        $this->verify($evidence, 'verified');

        return EvidenceCriterionMapping::create(['evidence_id' => $evidence->id, 'criterion_id' => $this->standards[FrameworkImporter::SAMPLE_PREFIX . $code]['levels'][$level], 'mapping_source' => 'manual', 'status' => 'confirmed'])->load('evidence');
    }

    private function verify(Evidence $evidence, string $status, ?string $expiry = null): void
    {
        $expert = $this->staff['chuyen-gia'];
        app(VerifyEvidenceAction::class)->handle($evidence->fresh(), $expert->person, $expert, new VerifyEvidenceData($status, 'manual_review', 'Dữ liệu mẫu', $expiry));
    }

    private function gap(Person $person, string $key, ?string $slug = null): void
    {
        app(RunGapAnalysisAction::class)->handle($person, $this->profiles[$slug ?? self::PEOPLE[$key][1]][self::PEOPLE[$key][0]]);
    }

    private function remove(): int
    {
        $organizations = DB::table('organizations')->whereIn('slug', [self::ENTERPRISE, self::AGENCY])->pluck('id');
        if ($organizations->isEmpty()) {
            $this->info('✓ Không có dữ liệu mẫu để gỡ.');

            return self::SUCCESS;
        }

        $keys    = array_keys(self::PEOPLE);
        $users   = DB::table('users')->whereIn('email', array_map(self::email(...), [...$keys, ...array_keys(self::STAFF)]))->pluck('id');
        $created = DB::table('persons')->whereIn('user_id', $users)->pluck('id')
            ->merge(collect($keys)->map(fn ($key) => PersonIdentifier::findPersonByValue(self::nationalId($key))?->id)->filter())->unique();
        $created = $created->merge(DB::table('persons')->whereIn('merged_into_person_id', $created)->pluck('id'))->unique()->values();
        $this->assertOnlySamples($organizations, $created, $users);

        $count = $created->count();
        try {
            $this->deleteResults($organizations);
            DB::table('consents')->whereIn('organization_id', $organizations)->delete();
            DB::table('person_merges')->whereIn('source_person_id', $created)->delete();
            LaborProfile::whereIn('person_id', $created)->get()->each->delete();
            DB::table('persons')->whereIn('id', Membership::withTrashed()->whereIn('organization_id', $organizations)->pluck('person_id'))->update(['is_independent' => true]);
            DB::table('membership_hr_details')->whereIn('membership_id', DB::table('memberships')->whereIn('organization_id', $organizations)->select('id'))->delete();
            DB::table('memberships')->whereIn('organization_id', $organizations)->delete();
            DB::table('persons')->whereIn('id', $created)->whereNotNull('merged_into_person_id')->delete();
            DB::table('persons')->whereIn('id', $created)->delete();
            DB::table('model_has_roles')->where('model_type', (new User())->getMorphClass())->whereIn('model_id', $users)->delete();
            DB::table('users')->whereIn('id', $users)->delete();
            DB::table('role_profiles')->whereIn('organization_id', $organizations)->delete();
            DB::table('job_positions')->whereIn('organization_id', $organizations)->delete();
            DB::table('organizations')->whereIn('id', $organizations)->delete();
        } catch (QueryException $e) {
            report($e);
            throw new DomainException('Dữ liệu mẫu đang được dùng ở phân hệ khác, hoặc kỳ giả lập đã gửi duyệt, chưa gỡ gì.');
        }
        SampleFramework::remove(self::FRAMEWORK);
        $this->info("✓ Đã gỡ 2 đơn vị mẫu, {$count} dòng người và khung " . self::FRAMEWORK . '. Lao động mẫu dùng chung và nhật ký được giữ lại.');

        return self::SUCCESS;
    }

    /** Người dùng có thể đã thêm người khác vào đơn vị mẫu, hoặc đưa người mẫu sang đơn vị khác: nhiều khóa ngoại xóa dây chuyền nên phải tự kiểm tra. */
    private function assertOnlySamples(Collection $organizations, Collection $created, Collection $users): void
    {
        $members = DB::table('memberships')->whereIn('organization_id', $organizations)->pluck('person_id')->unique()->diff($created);
        $reused  = DB::table('consents')->whereIn('person_id', $members)->where('proof_reference', SeedPilotPositions::PROOF)->pluck('person_id');
        if ($members->diff($reused)->isNotEmpty() || DB::table('users')->whereIn('organization_id', $organizations)->whereNotIn('id', $users)->exists()) {
            throw new DomainException('Đơn vị mẫu đang có người được thêm sau, chưa gỡ gì.');
        }
        $outside = fn (string $table) => DB::table($table)->whereIn('person_id', $created)->whereNotIn('organization_id', $organizations)->exists();
        if ($outside('memberships') || $outside('evidences') || $outside('twin_state_nodes') || $outside('consents')) {
            throw new DomainException('Người mẫu đang có dữ liệu ở đơn vị khác, chưa gỡ gì.');
        }
    }

    private function deleteResults(Collection $organizations): void
    {
        $ids    = fn (string $table, string $column, $values) => DB::table($table)->whereIn($column, $values)->pluck('id');
        $delete = fn (string $table, string $column, $values) => DB::table($table)->whereIn($column, $values)->delete();

        $analyses = $ids('gap_analyses', 'role_profile_id', $ids('role_profiles', 'organization_id', $organizations));
        $items    = $ids('gap_analysis_items', 'gap_analysis_id', $analyses);
        $delete('gap_missing_requirements', 'gap_analysis_item_id', $items);
        $delete('gap_analysis_items', 'id', $items);
        $delete('gap_analyses', 'id', $analyses);

        $nodes     = $ids('twin_state_nodes', 'organization_id', $organizations);
        $snapshots = DB::table('twin_snapshots')->whereIn('state_node_id', $nodes)->orderByDesc('version_number')->get(['id', 'trigger_event_id']);
        $delete('twin_snapshot_inputs', 'snapshot_id', $snapshots->pluck('id'));
        $delete('twin_snapshot_contexts', 'snapshot_id', $snapshots->pluck('id'));
        DB::table('twin_state_nodes')->whereIn('id', $nodes)->update(['current_snapshot_id' => null]);
        foreach ($snapshots as $snapshot) {
            DB::table('twin_snapshots')->where('id', $snapshot->id)->delete(); // bản sau trỏ về bản trước, nên xóa từ mới đến cũ
        }
        $delete('twin_state_nodes', 'id', $nodes);

        $cycles      = $ids('appraisal_cycles', 'organization_id', $organizations);
        $assignments = $ids('appraisal_assignments', 'cycle_id', $cycles);
        $forms       = $ids('appraisal_forms', 'assignment_id', $assignments);
        $results     = $ids('appraisal_criterion_results', 'form_id', $forms);
        $evidences   = $ids('evidences', 'organization_id', $organizations);
        DB::table('twin_update_events')->whereIn('id', $snapshots->pluck('trigger_event_id')->filter())->orWhereIn('source_object_id', $forms->merge($evidences))->delete();
        $delete('appraisal_result_evidences', 'criterion_result_id', $results);
        $delete('appraisal_criterion_results', 'id', $results);
        $delete('appraisal_forms', 'id', $forms);
        $delete('appraisal_assignments', 'id', $assignments);
        $delete('appraisal_cycles', 'id', $cycles);

        $sources = DB::table('evidences')->whereIn('id', $evidences)->pluck('evidence_source_id');
        $delete('evidences', 'id', $evidences);
        $delete('evidence_sources', 'id', $sources);
    }
}
