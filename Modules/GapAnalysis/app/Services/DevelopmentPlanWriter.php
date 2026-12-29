<?php

namespace Modules\GapAnalysis\Services;

use App\Enums\ExchangeStatus;
use App\Enums\TrainingDataStatus;
use App\Models\Person;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use Closure;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\GapAnalysis\Enums\DevelopmentActivityStatus as ActivityStatus;
use Modules\GapAnalysis\Enums\DevelopmentActivityType;
use Modules\GapAnalysis\Enums\DevelopmentPlanStatus as Status;
use Modules\GapAnalysis\Enums\GapAnalysisStatus;
use Modules\GapAnalysis\Enums\GapCategory;
use Modules\GapAnalysis\Models\DevelopmentActivity;
use Modules\GapAnalysis\Models\DevelopmentPlan;
use Modules\GapAnalysis\Models\DevelopmentPlanGoal;
use Modules\GapAnalysis\Models\GapAnalysis;

/**
 * Kế hoạch học tập lập từ báo cáo khoảng cách. Chỉ sửa nội dung khi còn nháp; người duyệt phải khác người lập, người sửa gần nhất và người học.
 *
 * Học xong không làm tăng mức năng lực: lớp này không ghi vào Bản sao số, mức chỉ đổi khi có minh chứng được đánh giá lại.
 */
class DevelopmentPlanWriter
{
    /** Các năng lực đã biết mức hiện tại và còn dưới yêu cầu. Năng lực chưa đủ dữ liệu phải được đánh giá trước. */
    public static function gaps(GapAnalysis $analysis): Collection
    {
        return $analysis->items->filter(fn ($item) => $item->numeric_gap > 0
            && in_array($item->gap_category, [GapCategory::NeedsReinforcement, GapCategory::Unmet], true))->values();
    }

    public function open(GapAnalysis $analysis, string $name, string $startDate, string $targetDate, User $actor): DevelopmentPlan
    {
        return DB::transaction(function () use ($analysis, $name, $startDate, $targetDate, $actor) {
            Person::whereKey($analysis->person_id)->lockForUpdate()->firstOrFail();
            $analysis = GapAnalysis::with('items.roleProfileCompetency')->findOrFail($analysis->id);
            if ($analysis->status !== GapAnalysisStatus::Draft) {
                throw new DomainException('Báo cáo khoảng cách này đã có bản mới hơn. Hãy lập kế hoạch từ bản mới nhất.');
            }
            if (DevelopmentPlan::where('person_id', $analysis->person_id)->whereIn('status', Status::OPEN)
                ->whereHas('gapAnalysis', fn ($q) => $q->where('role_profile_id', $analysis->role_profile_id))->exists()) {
                throw new DomainException('Người này đang có một kế hoạch cho vị trí này. Hãy kết thúc hoặc hủy kế hoạch đó trước.');
            }
            $gaps = self::gaps($analysis);
            if ($gaps->isEmpty()) {
                throw new DomainException('Báo cáo này không có năng lực nào đã đánh giá mà còn thiếu.');
            }
            $this->assertDates($startDate, $targetDate);

            $plan = DevelopmentPlan::create([
                'person_id' => $analysis->person_id, 'gap_analysis_id' => $analysis->id, 'name' => $name,
                'start_date' => $startDate, 'target_date' => $targetDate, 'created_by' => $actor->id, 'edited_by' => $actor->id,
            ]);
            foreach ($gaps as $item) {
                $required = $item->roleProfileCompetency->target_level;
                $plan->goals()->create([
                    'role_profile_competency_id' => $item->role_profile_competency_id, 'baseline_snapshot_id' => $item->current_snapshot_id,
                    'baseline_level' => $required - (int) $item->numeric_gap, 'target_level' => $required,
                ]);
            }

            return $this->log('created', $plan, $actor);
        });
    }

    public function retarget(DevelopmentPlanGoal $goal, int $level, User $actor): void
    {
        $this->edit($goal->development_plan_id, 'goal_changed', $actor, fn () => $goal->fresh()->update(['target_level' => $level]));
    }

    public function removeGoal(DevelopmentPlanGoal $goal, User $actor): void
    {
        $this->edit($goal->development_plan_id, 'goal_removed', $actor, function (DevelopmentPlan $plan) use ($goal) {
            if ($plan->goals()->count() === 1) {
                throw new DomainException('Kế hoạch phải còn ít nhất một mục tiêu.');
            }
            if ($goal->activities()->where('status', '!=', ActivityStatus::Planned)->exists()) {
                throw new DomainException('Mục tiêu này đã có hoạt động được thực hiện nên không bỏ được.');
            }
            $goal->delete();
        });
    }

    /**
     * Khóa học chọn được: ngành đã xác nhận dạy ra đúng nghề của vị trí, và đơn đặt hàng cho nghề đó mà cơ sở đã nhận.
     * Lọc theo nghề, vì danh mục chưa có bảng nối ngành đào tạo với từng năng lực.
     *
     * @param  string|null  $organizationId  chỉ lấy đơn của tổ chức này; null = mọi tổ chức
     * @return array<string, string> offering:id hoặc order:id => tên hiển thị
     */
    public function courses(DevelopmentPlan $plan, ?string $organizationId): array
    {
        $code = substr((string) $plan->gapAnalysis->roleProfile->jobPosition?->jobCategory?->code, 0, 4);
        if (strlen($code) < 4) {
            return [];
        }
        $sameJob = fn ($q) => $q->where('code', 'like', "{$code}%");

        $orders = TrainingOrder::involving($organizationId)->where('status', ExchangeStatus::Accepted)->whereHas('jobCategory', $sameJob)->with(['provider', 'academicMajor'])->get()
            ->mapWithKeys(fn ($o) => ["order:{$o->id}" => "Đơn đặt hàng {$o->quantity} người: {$o->provider->name} – {$o->academicMajor->optionLabel()}"]);
        $offerings = TrainingOffering::withoutTenant()->where('status', TrainingDataStatus::Confirmed)->whereHas('jobCategory', $sameJob)
            ->with(['organization', 'academicMajor', 'period'])->get()->sortByDesc('period.starts_on')->unique(fn ($o) => "{$o->organization_id}|{$o->academic_major_id}")
            ->mapWithKeys(fn ($o) => ["offering:{$o->id}" => "{$o->organization->name} – {$o->academicMajor->optionLabel()}"]);

        return [...$orders, ...$offerings];
    }

    /**
     * @param  array{type: string, name?: ?string, course?: ?string, expected_result: string, expected_evidence: string, start_date: string, due_date: string}  $data
     * @param  string|null  $organizationId  như courses()
     */
    public function addActivity(DevelopmentPlanGoal $goal, array $data, ?string $organizationId, User $actor): void
    {
        $this->edit($goal->development_plan_id, 'activity_added', $actor, function (DevelopmentPlan $plan) use ($goal, $data, $organizationId) {
            $this->assertDates($data['start_date'], $data['due_date']);
            if ($data['start_date'] < $plan->start_date->format('Y-m-d') || $data['due_date'] > $plan->target_date->format('Y-m-d')) {
                throw new DomainException('Hoạt động phải nằm trong thời gian của kế hoạch.');
            }
            $course = [];
            if ($data['type'] === DevelopmentActivityType::Course->value && ($data['course'] ?? null)) {
                array_key_exists($data['course'], $this->courses($plan, $organizationId)) || throw new DomainException('Khóa học này không còn chọn được cho vị trí này.');
                $course = $this->course($plan, ...explode(':', $data['course'], 2));
            }
            $name = trim((string) ($data['name'] ?? '')) ?: ($course['name'] ?? throw new DomainException('Nhập tên hoạt động, hoặc chọn một khóa học.'));

            $goal->activities()->create([
                ...$course, 'name' => $name, 'type' => $data['type'], 'expected_result' => $data['expected_result'],
                'expected_evidence' => $data['expected_evidence'], 'start_date' => $data['start_date'], 'due_date' => $data['due_date'],
            ]);
        });
    }

    public function removeActivity(DevelopmentActivity $activity, User $actor): void
    {
        $this->edit($activity->goal->development_plan_id, 'activity_removed', $actor, function () use ($activity) {
            if ($activity->fresh()->status !== ActivityStatus::Planned) {
                throw new DomainException('Hoạt động đã thực hiện thì không xóa được.');
            }
            $activity->delete();
        });
    }

    public function approve(DevelopmentPlan $plan, User $actor): void
    {
        $this->change($plan->id, 'approved', $actor, function (DevelopmentPlan $plan) use ($actor) {
            $this->assertStatus($plan, Status::Draft);
            if (in_array($actor->id, [$plan->created_by, $plan->edited_by], true)) {
                throw new DomainException('Người duyệt phải khác người lập và người sửa gần nhất.');
            }
            if ($plan->person->user_id === $actor->id) {
                throw new DomainException('Người học không tự duyệt kế hoạch của mình.');
            }
            $this->eachGoal($plan, fn (Collection $activities) => $activities->contains(fn ($a) => $a->status !== ActivityStatus::Cancelled), 'chưa có hoạt động học tập');
            // Kế hoạch mở lại để sửa thì có thể đã học dở.
            $started = $plan->goals->flatMap->activities->contains(fn ($a) => in_array($a->status, [ActivityStatus::InProgress, ActivityStatus::Completed], true));
            $plan->forceFill(['status' => $started ? Status::InProgress : Status::Approved, 'approved_by' => $actor->id, 'approved_at' => now()])->save();
        });
    }

    /** Đưa về nháp để sửa; phải duyệt lại. Người mở lại thành người lập, nên người duyệt lần sau phải là người khác. */
    public function reopen(DevelopmentPlan $plan, User $actor): void
    {
        $this->change($plan->id, 'reopened', $actor, function (DevelopmentPlan $plan) use ($actor) {
            $this->assertStatus($plan, Status::Approved, Status::InProgress);
            $plan->forceFill(['status' => Status::Draft, 'created_by' => $actor->id, 'edited_by' => $actor->id, 'approved_by' => null, 'approved_at' => null])->save();
        });
    }

    public function move(DevelopmentActivity $activity, ActivityStatus $to, User $actor): void
    {
        $this->change($activity->goal->development_plan_id, "activity_{$to->value}", $actor, function (DevelopmentPlan $plan) use ($activity, $to) {
            $this->assertStatus($plan, Status::Approved, Status::InProgress);
            $activity = $activity->fresh();
            if (! in_array($to, $activity->status->next(), true)) {
                throw new DomainException("Hoạt động đang \"{$activity->status->label()}\", không chuyển sang \"{$to->label()}\" được.");
            }
            $activity->forceFill(['status' => $to, 'completed_at' => $to === ActivityStatus::Completed ? now() : null])->save();
            if ($to === ActivityStatus::InProgress && $plan->status === Status::Approved) {
                $plan->forceFill(['status' => Status::InProgress])->save();
            }
        });
    }

    public function complete(DevelopmentPlan $plan, User $actor): void
    {
        $this->change($plan->id, 'completed', $actor, function (DevelopmentPlan $plan) {
            $this->assertStatus($plan, Status::InProgress);
            if ($plan->goals->flatMap->activities->contains(fn ($a) => $a->status->next() !== [])) {
                throw new DomainException('Còn hoạt động chưa xong.');
            }
            $this->eachGoal($plan, fn (Collection $activities) => $activities->contains('status', ActivityStatus::Completed), 'chưa có hoạt động nào hoàn thành');
            $plan->forceFill(['status' => Status::Completed])->save();
        });
    }

    public function cancel(DevelopmentPlan $plan, string $note, User $actor): void
    {
        $this->change($plan->id, 'cancelled', $actor, function (DevelopmentPlan $plan) use ($note) {
            $this->assertStatus($plan, ...Status::OPEN);
            if (trim($note) === '') {
                throw new DomainException('Nêu lý do hủy.');
            }
            $plan->forceFill(['status' => Status::Cancelled, 'closed_note' => $note])->save();
        });
    }

    /** Khóa đơn để hai kế hoạch thêm cùng lúc không vượt số người đã đặt. Mỗi người chỉ chiếm một chỗ dù học cho nhiều mục tiêu. */
    private function course(DevelopmentPlan $plan, string $kind, string $id): array
    {
        if ($kind === 'offering') {
            $offering = TrainingOffering::withoutTenant()->with('academicMajor')->findOrFail($id);

            return ['name' => $offering->academicMajor->optionLabel(), 'provider_id' => $offering->organization_id, 'training_offering_id' => $offering->id];
        }

        $order = TrainingOrder::whereKey($id)->with('academicMajor')->lockForUpdate()->firstOrFail();
        $taken = DevelopmentPlan::where('person_id', '!=', $plan->person_id)->where('status', '!=', Status::Cancelled)
            ->whereHas('goals.activities', fn ($q) => $q->where('training_order_id', $order->id)->where('status', '!=', ActivityStatus::Cancelled))->distinct()->count('person_id');
        if ($taken >= $order->quantity) {
            throw new DomainException("Đơn đặt hàng này đã đủ {$order->quantity} người.");
        }

        return ['name' => $order->academicMajor->optionLabel(), 'provider_id' => $order->provider_id, 'training_order_id' => $order->id];
    }

    private function eachGoal(DevelopmentPlan $plan, Closure $passes, string $problem): void
    {
        foreach ($plan->goals as $goal) {
            $passes($goal->activities) || throw new DomainException("Mục tiêu \"{$goal->label()}\" {$problem}.");
        }
    }

    private function assertDates(string $start, string $end): void
    {
        if (Carbon::parse($end)->lt(Carbon::parse($start))) {
            throw new DomainException('Ngày kết thúc phải từ ngày bắt đầu trở đi.');
        }
    }

    private function assertStatus(DevelopmentPlan $plan, Status ...$allowed): void
    {
        if (! in_array($plan->status, $allowed, true)) {
            throw new DomainException("Kế hoạch đang ở trạng thái \"{$plan->status->label()}\", không làm được việc này.");
        }
    }

    private function edit(string $planId, string $action, User $actor, Closure $apply): void
    {
        $this->change($planId, $action, $actor, function (DevelopmentPlan $plan) use ($apply, $actor) {
            $this->assertStatus($plan, Status::Draft);
            $apply($plan);
            $plan->update(['edited_by' => $actor->id]);
        });
    }

    private function change(string $planId, string $action, User $actor, Closure $apply): void
    {
        DB::transaction(function () use ($planId, $action, $actor, $apply) {
            $plan = DevelopmentPlan::whereKey($planId)->lockForUpdate()->firstOrFail();
            $plan->load(['person', 'goals.activities', 'goals.roleProfileCompetency.competency', 'gapAnalysis.roleProfile.jobPosition.jobCategory']);
            $apply($plan);
            $this->log($action, $plan, $actor);
        });
    }

    private function log(string $action, DevelopmentPlan $plan, User $actor): DevelopmentPlan
    {
        ActivityLogger::log('gapanalysis', "development_plan.{$action}", $plan, ['actor_id' => $actor->id, 'status' => $plan->status->value]);

        return $plan;
    }
}
