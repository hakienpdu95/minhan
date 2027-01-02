<?php

namespace App\Console\Commands;

use App\Enums\ConsentPurpose;
use App\Enums\EducationLevel;
use App\Enums\RoleEnum;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\Person;
use App\Models\ReportingPeriod;
use App\Models\TrainingOffering;
use App\Models\TrainingOfferingCompetency;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\OrderParticipants;
use App\Services\TrainingOrderWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Support\SamplePeriods;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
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
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Modules\Organization\Enums\MemberRole;
use Modules\Organization\Services\MembershipSyncService;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * Dữ liệu mẫu cho đào tạo nâng cao, chạy sau sample:core-twin: 12 người kho (vị trí kho từ 8 lên 20 người), 3 cơ sở bồi dưỡng, 8 khóa K1–K8,
 * một bản tổng hợp đã chốt và 2 đơn. Đối chiếu khóa nào khớp ai: docs/dac-ta-dot-b.md.
 */
class SeedUpskilling extends Command
{
    public const CENTER = 'mau-boi-duong-';

    public const APPROVER = 'duyet-don';

    private const PROOF = 'PHIEU-MAU-NANG-CAO';

    private const NOTE = 'Dữ liệu mẫu';

    private const WAREHOUSE = 'MAU-LOI-VT-01';

    /** Cấp hiện tại ở LOI-01 của 12 người: 7 người L2, 2 người chưa đạt L1, 3 người L1. Các năng lực khác đều đạt mục tiêu. */
    private const LEVELS = [2, 2, 2, 2, 2, 2, 2, 0, 0, 1, 1, 1];

    private const PEOPLE = 'Người mẫu kho ';

    /** Khóa => [cơ sở, mã ngành, trình độ, đã xác nhận, mã Bộ chuẩn => [đầu vào, đầu ra]]. */
    public const COURSES = [
        'K1' => ['1', '8401021', EducationLevel::Elementary, true, ['LOI-01' => [0, 3], 'LOI-02' => [0, 3], 'LOI-03' => [0, 3], 'LOI-05' => [0, 3]]],
        'K2' => ['1', '4802014', EducationLevel::Elementary, true, ['LOI-01' => [2, 4], 'LOI-06' => [2, 4]]],
        'K3' => ['2', '340452', EducationLevel::College, true, ['LOI-01' => [1, 2], 'LOI-02' => [1, 3], 'LOI-05' => [1, 3]]],
        'K4' => ['2', '480206', EducationLevel::College, true, ['LOI-01' => [2, 4], 'LOI-06' => [2, 4], 'LOI-02' => [1, 3], 'LOI-03' => [1, 3], 'LOI-04' => [1, 3]]],
        'K5' => ['2', '850202', EducationLevel::College, true, ['LOI-05' => [2, 3]]],
        'K6' => ['3', '7340404', EducationLevel::Bachelor, true, ['LOI-02' => [3, 4], 'LOI-03' => [3, 4], 'LOI-04' => [3, 4], 'LOI-07' => [3, 4], 'LOI-08' => [3, 4]]],
        'K7' => ['3', '340406', EducationLevel::College, false, ['LOI-04' => [0, 3]]], // cố ý chưa xác nhận
        'K8' => ['3', '340123', EducationLevel::College, true, []],                      // cố ý không khai năng lực
    ];

    protected $signature = 'sample:upskilling {--remove : Gỡ toàn bộ dữ liệu mẫu này}';

    protected $description = 'Nạp hoặc gỡ dữ liệu mẫu của đào tạo nâng cao (chạy sau sample:core-twin, gỡ trước nó)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }
        $team = getPermissionsTeamId();
        try {
            $this->option('remove') ? SamplePeriods::unlocked(fn () => DB::transaction(fn () => $this->remove())) : DB::transaction(fn () => $this->seed());

            return self::SUCCESS;
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'foreign key constraint')) {
                throw $e;
            }
            report($e);
            $this->error('Dữ liệu mẫu đang được dùng ở phân hệ khác, chưa gỡ gì.');

            return self::FAILURE;
        } finally {
            setPermissionsTeamId($team);
        }
    }

    private function seed(): void
    {
        if ($this->centers()->exists()) {
            $this->info('✓ Dữ liệu mẫu đã có.');

            return;
        }
        $enterprise = Organization::where('slug', SeedCoreTwin::ENTERPRISE)->first() ?? throw new DomainException('Chưa có đơn vị mẫu. Chạy sample:core-twin trước.');
        $framework  = CompetencyFramework::where('code', SeedCoreTwin::FRAMEWORK)->where('status', 'active')->firstOrFail();
        $manager    = User::where('email', SeedCoreTwin::email('quan-ly-1'))->firstOrFail();
        $standards  = $framework->competencyVersions()->with(['competency', 'proficiencyLevels.criteria'])->get()->keyBy(fn ($version) => substr($version->competency->code, 4));
        $profile    = RoleProfile::where('organization_id', $enterprise->id)->where('status', RoleProfileStatus::Active)->whereRelation('jobPosition', 'code', self::WAREHOUSE)->firstOrFail();

        $approver = $this->account(self::APPROVER, 'Người duyệt đơn mẫu', $enterprise, RoleEnum::OrgManager);
        $people   = $this->people($enterprise, $framework, $profile, $standards, $manager);
        [$courses, $staff] = $this->courses($framework, $standards);

        $summary = app(GapSummaryBuilder::class)->draft($enterprise->id, $profile->job_position_id, $manager);
        app(GapSummaryBuilder::class)->finalize($summary, $manager);

        // Đơn đang học ở K1 có hai học viên, đơn chờ trả lời ở K3.
        $writer = app(TrainingOrderWriter::class);
        $line   = fn (int $from, int $to, int $quantity) => [['competency_id' => $standards['LOI-01']->competency_id, 'from_level' => $from, 'to_level' => $to, 'quantity' => $quantity]];
        $due    = today()->addMonths(3)->format('Y-m-d');
        $order  = $writer->placeUpskilling($summary, $courses['K1']->id, 5, $line(0, 3, 5), $due, self::NOTE, $manager);
        $writer->accept($order, 'Khai giảng sau 2 tuần', $staff['1']);
        $writer->start($order, $staff['1']);
        foreach ([$people[0], $people[7]] as $person) {
            app(OrderParticipants::class)->add($order->fresh(), $person->id, [$order->lines()->sole()->id], $manager);
        }
        $writer->placeUpskilling($summary, $courses['K3']->id, 2, $line(1, 2, 2), $due, self::NOTE, $manager);

        $this->info('✓ 12 người kho, 3 cơ sở bồi dưỡng, 8 khóa, 1 bản tổng hợp đã chốt, 2 đơn. Tài khoản: ' . $manager->email . ' (lập đơn), ' . $approver->email . ' (duyệt), ' . collect($staff)->pluck('email')->join(', ') . '.');
    }

    /** @return list<Person> */
    private function people(Organization $enterprise, CompetencyFramework $framework, RoleProfile $profile, Collection $standards, User $manager): array
    {
        $cycle   = AppraisalCycle::create(['organization_id' => $enterprise->id, 'name' => 'Đợt mẫu lần 1, vị trí kho', 'start_date' => today()->subDays(20), 'end_date' => today()->addDays(10), 'status' => 'active']);
        $targets = $profile->competencies()->with('competency')->get()->mapWithKeys(fn ($row) => [substr($row->competency->code, 4) => $row->target_level])->all();
        $people  = [];
        foreach (self::LEVELS as $index => $level) {
            $person  = Person::create(['full_name' => self::PEOPLE . sprintf('%02d', $index + 1)])->markSynthetic();
            $purpose = ConsentPurpose::CompetencyTwin;
            app(MembershipSyncService::class)->joinWithoutAccount($person, $enterprise, self::PROOF, $manager, $profile->job_position_id);
            Consent::grant($person, $enterprise, $purpose, $purpose->categories(), $purpose->policyVersion(), self::PROOF, recordedBy: $manager);
            $form = app(StoreAppraisalAssignmentAction::class)->handle($cycle, new StoreAppraisalAssignmentData($person->id, $manager->person->id, $profile->id, 'manager', $framework->id, $cycle->end_date->format('Y-m-d')))->form->fresh();
            foreach (['LOI-01' => $level] + $targets as $code => $value) {
                app(StoreAppraisalCriterionResultAction::class)->handle($form, new StoreAppraisalCriterionResultData(
                    criterion_id: $standards[$code]->proficiencyLevels->firstWhere('level_value', $value ?: 1)->criteria->firstOrFail()->id, confidence_level: 3, is_insufficient_data: false,
                    mapping_ids: [], justification_reason: 'Dữ liệu mẫu: quan sát trực tiếp.', is_below_first_level: $value === 0,
                ));
            }
            app(SubmitAppraisalFormAction::class)->handle($form->fresh());
            app(CompleteAppraisalFormAction::class)->handle($form->fresh());
            $people[] = $person;
        }

        return $people;
    }

    /** @return array{0: array<string, TrainingOffering>, 1: array<string, User>} */
    private function courses(CompetencyFramework $framework, Collection $standards): array
    {
        $period   = ReportingPeriod::where('code', 'MOCK-2027')->first() ?? throw new DomainException('Chưa có kỳ giả lập. Chạy LaborMockSeeder trước.');
        $reviewer = User::where('email', 'regulator@demo.test')->first() ?? throw new DomainException('Chưa có tài khoản regulator@demo.test để xác nhận khóa học.');
        $source   = DataSource::where('code', 'MOCK')->firstOrFail()->id;
        [$courses, $staff, $centers] = [[], [], []];
        foreach (['1', '2', '3'] as $key) {
            $centers[$key] = Organization::create(['name' => "Cơ sở bồi dưỡng mẫu {$key}", 'slug' => self::CENTER . $key, 'status' => 'active', 'org_type' => 'enterprise'])->markSynthetic();
            $staff[$key]   = $this->account("boi-duong-{$key}", "Cán bộ cơ sở bồi dưỡng mẫu {$key}", $centers[$key], RoleEnum::TrainingCenter);
        }
        foreach (self::COURSES as $name => [$key, $major, $level, $confirmed, $taught]) {
            $major  = AcademicMajor::where('code', $major)->where('education_level', $level)->first() ?? throw new DomainException("Thiếu ngành {$major} trong danh mục. Chạy ReferenceDataSeeder trước.");
            $course = $courses[$name] = TrainingOffering::create(['organization_id' => $centers[$key]->id, 'period_id' => $period->id, 'data_source_id' => $source, 'academic_major_id' => $major->id, 'enrollment_quota' => 30, 'entered_by' => $staff[$key]->id]);
            foreach ($taught as $code => [$entry, $exit]) {
                TrainingOfferingCompetency::create(['training_offering_id' => $course->id, 'framework_version_id' => $framework->id, 'competency_id' => $standards[$code]->competency_id, 'entry_level' => $entry, 'exit_level' => $exit]);
            }
            $confirmed && $course->confirm($reviewer);
        }

        return [$courses, $staff];
    }

    private function account(string $key, string $name, Organization $organization, RoleEnum $role): User
    {
        $user = User::create(['name' => $name, 'email' => SeedCoreTwin::email($key), 'password' => Hash::make('password'), 'organization_id' => $organization->id, 'email_verified_at' => now()]);
        app(MembershipSyncService::class)->ensurePerson($user)->markSynthetic();
        app(MembershipSyncService::class)->join($user, $organization, MemberRole::Manager);
        setPermissionsTeamId($organization->id);
        $user->unsetRelation('roles')->syncRoles([$role->value]);

        return $user->fresh();
    }

    /**
     * Đơn nâng cao và bản tổng hợp của đơn vị mẫu đều là dữ liệu giả lập (CSDL chặn dữ liệu thật), nên gỡ hết kể cả đơn người thử tự đặt.
     * Đợt đánh giá lại thì giữ, vì có phiếu của người mẫu khung lõi: chỉ tháo khỏi đơn, sample:core-twin --remove xóa sau.
     */
    private function remove(): void
    {
        $centers    = $this->centers()->pluck('id');
        $enterprise = Organization::where('slug', SeedCoreTwin::ENTERPRISE)->value('id');
        if ($centers->isEmpty()) {
            $this->info('✓ Không có dữ liệu mẫu để gỡ.');

            return;
        }
        $users   = User::withoutGlobalScopes()->whereIn('email', array_map(SeedCoreTwin::email(...), [self::APPROVER, 'boi-duong-1', 'boi-duong-2', 'boi-duong-3']))->pluck('id');
        $workers = DB::table('consents')->where('proof_reference', self::PROOF)->pluck('person_id')->unique()->values();
        $people  = DB::table('persons')->whereIn('user_id', $users)->pluck('id')->merge($workers);
        $foreign = DB::table('memberships')->whereIn('organization_id', $centers)->whereNotIn('person_id', $people)->exists() || DB::table('users')->whereIn('organization_id', $centers)->whereNotIn('id', $users)->exists()
            || DB::table('memberships')->whereIn('person_id', $people)->whereNotIn('organization_id', [...$centers, $enterprise])->exists() || DB::table('evidences')->whereIn('person_id', $people)->exists()
            || DB::table('persons')->whereIn('merged_into_person_id', $people)->exists() || DB::table('labor_profiles')->whereIn('person_id', $people)->exists()
            || TrainingOrder::whereIn('provider_id', $centers)->where('order_type', 'recruitment')->exists()
            || TrainingOffering::withoutTenant()->whereIn('organization_id', $centers)->whereNotIn('entered_by', $users)->exists();
        $foreign && throw new DomainException('Dữ liệu mẫu đã được dùng thêm ở chỗ khác (người, minh chứng, hồ sơ hoặc đơn tuyển dụng), chưa gỡ gì.');

        $orders = DB::table('training_orders')->where('order_type', 'upskilling')->where(fn ($q) => $q->where('organization_id', $enterprise)->orWhereIn('provider_id', $centers))->pluck('id');
        DB::table('appraisal_cycles')->whereIn('training_order_id', $orders)->update(['training_order_id' => null]);
        DB::table('training_orders')->whereIn('id', $orders)->delete();
        $orders->each(function (string $id) {
            // Liên kết trong thông báo không còn mở được, kể cả thông báo còn nằm trong hàng đợi.
            DB::table('notifications')->where('data', 'like', "%{$id}%")->delete();
            DB::table('jobs')->where('payload', 'like', "%{$id}%")->delete();
        });
        $since = DB::table('gap_summaries')->where('organization_id', $enterprise)->min('created_at');
        DB::table('gap_summaries')->where('organization_id', $enterprise)->delete();
        $this->deleteResults($people);
        $since && $this->restoreAnalyses($enterprise, $since);
        AppraisalCycle::where('organization_id', $enterprise)->where('name', 'Đợt mẫu lần 1, vị trí kho')->whereDoesntHave('assignments')->forceDelete();

        DB::table('training_offerings')->whereIn('organization_id', $centers)->delete();
        DB::table('consents')->whereIn('person_id', $people)->delete();
        DB::table('membership_hr_details')->whereIn('membership_id', DB::table('memberships')->whereIn('person_id', $people)->select('id'))->delete();
        DB::table('memberships')->whereIn('person_id', $people)->delete();
        DB::table('persons')->whereIn('id', $people)->delete();
        DB::table('model_has_roles')->where('model_type', (new User())->getMorphClass())->whereIn('model_id', $users)->delete();
        DB::table('users')->whereIn('id', $users)->delete();
        DB::table('organization_settings')->whereIn('organization_id', $centers)->delete();
        DB::table('organizations')->whereIn('id', $centers)->delete();
        $this->info("✓ Đã gỡ {$workers->count()} người kho, 3 cơ sở bồi dưỡng, {$orders->count()} đơn nâng cao và các bản tổng hợp của đơn vị mẫu. Nhật ký được giữ lại.");
    }

    /**
     * Lập và chốt bản tổng hợp chạy lại phân tích cho cả người của sample:core-twin. Bỏ các phân tích đó và trả phân tích trước về hiện hành;
     * người đã có kết quả đánh giá mới trong lúc thử thì giữ phân tích mới nhất, vì phân tích trước không còn đúng.
     */
    private function restoreAnalyses(string $enterprise, string $since): void
    {
        $rows = DB::table('gap_analyses')->whereIn('role_profile_id', DB::table('role_profiles')->where('organization_id', $enterprise)->select('id'))->orderByDesc('id')->get(['id', 'person_id', 'role_profile_id', 'created_at']);
        foreach ($rows->groupBy(fn ($row) => "{$row->person_id}|{$row->role_profile_id}") as $chain) {
            $changed = DB::table('twin_snapshots')->where('created_at', '>=', $since)->whereIn('state_node_id', DB::table('twin_state_nodes')->where('person_id', $chain[0]->person_id)->where('organization_id', $enterprise)->select('id'))->exists();
            $extra   = $chain->where('created_at', '>=', $since)->slice($changed ? 1 : 0)->pluck('id');
            if ($extra->isEmpty()) {
                continue;
            }
            $this->deleteAnalyses($extra);
            DB::table('gap_analyses')->where('id', $chain->pluck('id')->diff($extra)->first())->update(['status' => 'draft']);
        }
    }

    private function deleteAnalyses(Collection $analyses): void
    {
        $items = DB::table('gap_analysis_items')->whereIn('gap_analysis_id', $analyses)->pluck('id');
        DB::table('gap_missing_requirements')->whereIn('gap_analysis_item_id', $items)->delete();
        DB::table('gap_analysis_items')->whereIn('id', $items)->delete();
        DB::table('gap_analyses')->whereIn('id', $analyses)->delete();
    }

    private function deleteResults(Collection $people): void
    {
        $ids    = fn (string $table, string $column, $values) => DB::table($table)->whereIn($column, $values)->pluck('id');
        $delete = fn (string $table, string $column, $values) => DB::table($table)->whereIn($column, $values)->delete();

        $this->deleteAnalyses($ids('gap_analyses', 'person_id', $people));

        $nodes     = $ids('twin_state_nodes', 'person_id', $people);
        $snapshots = DB::table('twin_snapshots')->whereIn('state_node_id', $nodes)->orderByDesc('version_number')->get(['id', 'trigger_event_id']);
        $delete('twin_snapshot_inputs', 'snapshot_id', $snapshots->pluck('id'));
        $delete('twin_snapshot_contexts', 'snapshot_id', $snapshots->pluck('id'));
        DB::table('twin_state_nodes')->whereIn('id', $nodes)->update(['current_snapshot_id' => null]);
        foreach ($snapshots as $snapshot) {
            DB::table('twin_snapshots')->where('id', $snapshot->id)->delete(); // bản sau trỏ về bản trước
        }
        $delete('twin_state_nodes', 'id', $nodes);

        $assignments = DB::table('appraisal_assignments')->whereIn('subject_person_id', $people)->orWhereIn('assessor_person_id', $people)->pluck('id');
        if (DB::table('appraisal_assignments')->whereIn('id', $assignments)->whereNotIn('subject_person_id', $people)->exists()) {
            throw new DomainException('Tài khoản mẫu đang là người chấm của người khác, chưa gỡ gì.');
        }
        $forms   = $ids('appraisal_forms', 'assignment_id', $assignments);
        $results = $ids('appraisal_criterion_results', 'form_id', $forms);
        DB::table('twin_update_events')->whereIn('id', $snapshots->pluck('trigger_event_id')->filter())->orWhereIn('source_object_id', $forms)->delete();
        $delete('appraisal_result_evidences', 'criterion_result_id', $results);
        $delete('appraisal_criterion_results', 'id', $results);
        $delete('appraisal_forms', 'id', $forms);
        $delete('appraisal_assignments', 'id', $assignments);
    }

    private function centers(): Builder
    {
        return Organization::where('slug', 'like', self::CENTER . '%');
    }
}
