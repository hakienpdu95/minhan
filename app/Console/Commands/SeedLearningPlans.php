<?php

namespace App\Console\Commands;

use App\Models\Person;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\GapAnalysis\Enums\DevelopmentActivityStatus as ActivityStatus;
use Modules\GapAnalysis\Enums\DevelopmentActivityType as Type;
use Modules\GapAnalysis\Enums\GapAnalysisStatus;
use Modules\GapAnalysis\Enums\GapCategory;
use Modules\GapAnalysis\Models\DevelopmentPlan;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\GapAnalysis\Services\DevelopmentPlanWriter;
use Modules\RoleProfile\Models\JobPosition;

/**
 * Báo cáo khoảng cách và kế hoạch học tập giả lập cho 5 người mẫu của sample:pilot-positions. Chỉ dev/test.
 *
 * Mức hiện tại là số giả lập ghi thẳng vào báo cáo khoảng cách. Không tạo Bản sao số, vì khung PT-KNL còn nháp và chuỗi đó
 * không sửa, xóa được. Nhận biết: người mẫu thí điểm, vị trí mã MAU-, báo cáo không có snapshot.
 */
class SeedLearningPlans extends Command
{
    private const MARK = ' (dữ liệu mẫu)';

    /** Vị trí => bước cuối của kế hoạch; null = mới có báo cáo khoảng cách. */
    private const CASES = ['MAU-06' => 'running', 'MAU-05' => 'approved', 'MAU-02' => 'draft', 'MAU-07' => 'completed', 'MAU-04' => null];

    protected $signature = 'sample:learning-plans {--remove : Gỡ toàn bộ dữ liệu mẫu này}';

    protected $description = 'Nạp hoặc gỡ báo cáo khoảng cách và kế hoạch học tập giả lập';

    public function handle(DevelopmentPlanWriter $writer): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }

        try {
            DB::transaction(fn () => $this->option('remove') ? $this->remove() : $this->seed($writer));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function seed(DevelopmentPlanWriter $writer): void
    {
        if ($this->analyses()->isNotEmpty()) {
            $this->info('✓ Đã có dữ liệu mẫu. Dùng --remove rồi chạy lại nếu muốn nạp mới.');

            return;
        }
        [$author, $approver] = [$this->user('org_manager'), $this->user('business_admin')];

        foreach (self::CASES as $code => $stage) {
            $analysis = $this->analysis($code);
            if ($stage === null) {
                continue;
            }
            $plan = $writer->open($analysis, 'Kế hoạch học tập 2027' . self::MARK, today()->format('Y-m-d'), today()->addYear()->format('Y-m-d'), $author);
            foreach ($plan->goals()->with('roleProfileCompetency.competency')->get() as $i => $goal) {
                $course = array_key_first($writer->courses($plan, null));
                $common = ['start_date' => today()->format('Y-m-d'), 'due_date' => today()->addMonths(6)->format('Y-m-d')];
                if ($i === 0) {
                    $writer->addActivity($goal, [...$common, 'type' => Type::Course->value, 'name' => $course ? null : 'Mô-đun cơ sở' . self::MARK, 'course' => $course,
                        'expected_result' => 'Hoàn thành khóa học' . self::MARK, 'expected_evidence' => EvidenceCategory::Certificate->value], null, $author);
                }
                $writer->addActivity($goal, [...$common, 'type' => ($i % 2 ? Type::Mentoring : Type::PracticalTask)->value, 'name' => ($i % 2 ? 'Kèm cặp tại nơi làm việc' : 'Bài thực hành tại xưởng') . self::MARK,
                    'expected_result' => 'Tự làm được việc ở mức mục tiêu' . self::MARK, 'expected_evidence' => EvidenceCategory::Product->value], null, $author);
            }
            if ($stage === 'draft') {
                continue;
            }
            $writer->approve($plan->fresh(), $approver);
            $activities = $plan->goals()->with('activities.goal')->get()->flatMap->activities;
            foreach (match ($stage) { 'completed' => $activities, 'running' => $activities->take(2), default => [] } as $i => $activity) {
                $writer->move($activity, ActivityStatus::InProgress, $author);
                if ($stage === 'completed' || $i === 0) {
                    $writer->move($activity, ActivityStatus::Completed, $author);
                }
            }
            if ($stage === 'completed') {
                $writer->complete($plan->fresh(), $author);
            }
        }

        $this->info('✓ ' . count(self::CASES) . ' báo cáo khoảng cách và ' . count(array_filter(self::CASES)) . ' kế hoạch học tập giả lập.');
    }

    /** Mức hiện tại giả lập lần lượt: dưới mức tối thiểu, bằng mức tối thiểu, đạt yêu cầu, chưa có dữ liệu. */
    private function analysis(string $code): GapAnalysis
    {
        $position = JobPosition::where('code', $code)->whereHas('organization', fn ($q) => $q->where('slug', 'demo'))->first() ?? throw new DomainException('Chưa có vị trí mẫu. Chạy sample:pilot-positions trước.');
        $profile  = $position->roleProfiles()->with('competencies')->firstOrFail();
        $person   = $this->people()->whereHas('laborProfiles', fn ($q) => $q->where('job_category_id', $position->job_category_id))->orderBy('full_name')->first()
            ?? throw new DomainException('Chưa có người lao động mẫu. Chạy sample:pilot-positions trước.');

        $analysis = GapAnalysis::create(['person_id' => $person->id, 'role_profile_id' => $profile->id, 'analyzed_at' => now(), 'status' => GapAnalysisStatus::Draft]);
        foreach ($profile->competencies->where('is_mandatory', true)->sortBy('competency_label')->values() as $i => $need) {
            $level = [max(1, $need->min_level - 1), $need->min_level, $need->target_level, null][$i % 4];
            $analysis->items()->create([
                'role_profile_competency_id' => $need->id, 'numeric_gap' => $level === null ? null : $need->target_level - $level,
                'gap_category' => match (true) {
                    $level === null                => GapCategory::InsufficientData,
                    $level >= $need->target_level  => GapCategory::Met,
                    $level >= $need->min_level     => GapCategory::NeedsReinforcement,
                    default                        => GapCategory::Unmet,
                },
            ]);
        }

        return $analysis;
    }

    private function remove(): void
    {
        $analyses = $this->analyses();
        $plans    = DevelopmentPlan::whereIn('gap_analysis_id', $analyses->modelKeys())->with('goals.activities')->get();
        // Hoạt động người dùng tự thêm không mang dấu dữ liệu mẫu.
        $typed = $plans->contains(fn ($plan) => ! str_ends_with($plan->name, self::MARK)
            || $plan->goals->flatMap->activities->contains(fn ($activity) => ! str_ends_with($activity->expected_result, self::MARK)));
        if ($typed) {
            throw new DomainException('Có kế hoạch hoặc hoạt động do người dùng thêm, chưa gỡ gì.');
        }

        $plans->each->delete();
        $analyses->each->forceDelete();
        $this->info("✓ Đã gỡ {$analyses->count()} báo cáo khoảng cách và {$plans->count()} kế hoạch học tập giả lập.");
    }

    /** @return Collection<int, GapAnalysis> */
    private function analyses(): Collection
    {
        return GapAnalysis::withTrashed()->whereIn('person_id', $this->people()->select('id'))
            ->whereHas('roleProfile.jobPosition', fn ($q) => $q->where('code', 'like', SeedPilotPositions::CODE_PREFIX . '%'))
            ->whereDoesntHave('items', fn ($q) => $q->whereNotNull('current_snapshot_id'))->get();
    }

    private function people(): Builder
    {
        return Person::whereHas('consents', fn ($q) => $q->where('proof_reference', SeedPilotPositions::PROOF))->whereHas('identifiers', fn ($q) => $q->where('is_synthetic', true));
    }

    private function user(string $name): User
    {
        return User::where('email', "{$name}@demo.test")->first() ?? throw new DomainException('Chưa có tài khoản demo.');
    }
}
