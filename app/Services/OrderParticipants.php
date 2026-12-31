<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\ParticipantStatus;
use App\Models\Membership;
use App\Models\Person;
use App\Models\TrainingOrder;
use App\Models\TrainingOrderParticipant;
use App\Models\TrainingOrderParticipantLine;
use App\Models\User;
use App\Support\TwinConsent;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\Twin\Models\TwinStateNode;

/** Học viên của đơn nâng cao và đợt đánh giá lại. Toàn bộ là việc riêng của đơn vị đặt hàng: không nơi nào ở đây báo cho cơ sở đào tạo. */
class OrderParticipants
{
    /** Số ngày mặc định của đợt đánh giá lại. */
    private const CYCLE_DAYS = 30;

    /** @param  list<string>  $lineIds  các năng lực trong đơn mà người này theo học */
    public function add(TrainingOrder $order, string $personId, array $lineIds, User $actor): TrainingOrderParticipant
    {
        return $this->locked($order, function (TrainingOrder $order) use ($personId, $lineIds, $actor) {
            $this->assertStatus($order, ExchangeStatus::RUNNING, 'Chỉ gắn học viên khi cơ sở đào tạo đã nhận đơn và chưa hoàn thành.');
            $person = Person::whereKey(Person::findOrFail($personId)->canonical()->id)->lockForUpdate()->firstOrFail();
            if (! $this->holdsPosition($order, $person)) {
                throw new DomainException('Người này không giữ vị trí của đơn trong đơn vị.');
            }
            TwinConsent::assert($person->id, $order->organization_id);
            if ($known = $order->participants()->whereIn('person_id', $person->groupIds())->first()) {
                throw new DomainException($known->status === ParticipantStatus::DroppedOut ? 'Người này đã thôi học ở đơn này.' : 'Người này đã có trong đơn.');
            }
            if ($order->participants()->seated()->count() >= $order->quantity) {
                throw new DomainException("Đơn chỉ đặt {$order->quantity} người, đã gắn đủ.");
            }
            $lines = $order->lines()->whereIn('id', $lineIds)->get();
            if ($lines->isEmpty() || $lines->count() !== count(array_unique($lineIds))) {
                throw new DomainException('Chọn ít nhất một năng lực của đơn.');
            }

            $participant = TrainingOrderParticipant::create(['training_order_id' => $order->id, 'person_id' => $person->id, 'added_by' => $actor->id]);
            foreach ($lines as $line) {
                $level = $this->currentLevel($person, $order->organization_id, $line->competency_id);
                if (! $line->accepts($level)) {
                    throw new DomainException("{$line->competency_label}: đơn dành cho người đang ở {$line->rangeLabel()}, người này " . ($level === null ? 'chưa có kết quả dùng được.' : 'đang ở ' . $line::levelLabel($level) . '.'));
                }
                if ($line->participantLines()->whereHas('participant', fn ($q) => $q->seated())->count() >= $line->quantity) {
                    throw new DomainException("{$line->competency_label}: đơn chỉ đặt {$line->quantity} người, đã gắn đủ.");
                }
                if (TrainingOrderParticipantLine::whereHas('orderCompetency', fn ($q) => $q->where('competency_id', $line->competency_id))->whereHas('participant', fn ($q) => $q->whereIn('person_id', $person->groupIds())->where('status', ParticipantStatus::Enrolled)
                    ->whereKeyNot($participant->id)->whereHas('order', fn ($o) => $o->whereIn('status', ExchangeStatus::RUNNING)))->exists()) {
                    throw new DomainException("{$line->competency_label}: người này đang học ở đơn khác.");
                }
                $participant->lines()->create(['order_competency_id' => $line->id, 'level_at_enrolment' => $level]);
            }
            $this->log('added', $order, $participant, $actor);

            return $participant;
        });
    }

    /** Thôi học thì phải nêu lý do; dòng được giữ nguyên, chỗ trả lại cho người khác và không đổi kết quả nữa. */
    public function setStatus(TrainingOrder $order, string $participantId, ParticipantStatus $status, User $actor, ?string $reason = null): void
    {
        $this->locked($order, function (TrainingOrder $order) use ($participantId, $status, $actor, $reason) {
            $this->assertStatus($order, [ExchangeStatus::Accepted, ExchangeStatus::InProgress, ExchangeStatus::Completed], 'Đơn đã đóng, không ghi kết quả học được.');
            $this->assertNoCycle($order);
            $participant = $order->participants()->findOrFail($participantId);
            if ($participant->status === ParticipantStatus::DroppedOut) {
                throw new DomainException('Học viên này đã thôi học, không đổi kết quả nữa.');
            }
            $dropping = $status === ParticipantStatus::DroppedOut;
            if ($dropping && $participant->status !== ParticipantStatus::Enrolled) {
                throw new DomainException('Học viên này đã học xong nên không ghi thôi học được.');
            }
            if ($dropping && trim((string) $reason) === '') {
                throw new DomainException('Nêu lý do thôi học.');
            }
            $participant->update(['status' => $status] + ($dropping ? ['dropped_at' => now(), 'dropped_reason' => trim($reason)] : []));
            $this->log('status_changed', $order, $participant, $actor);
        });
    }

    /** Đợt đánh giá lại: chỉ học viên hoàn thành, còn đồng ý, còn giữ vị trí; mỗi người chỉ được chấm các năng lực đã học. */
    public function reassess(TrainingOrder $order, string $assessorPersonId, AssessmentMethod $method, User $actor): AppraisalCycle
    {
        return $this->locked($order, function (TrainingOrder $order) use ($assessorPersonId, $method, $actor) {
            $this->assertStatus($order, [ExchangeStatus::Completed], 'Cơ sở đào tạo ghi hoàn thành rồi mới lập đợt đánh giá lại được.');
            $this->assertNoCycle($order);
            $learners = $this->eligible($order);
            if ($learners->isEmpty()) {
                throw new DomainException('Chưa có học viên nào đã hoàn thành, còn đồng ý và còn giữ vị trí.');
            }
            $summary   = $order->gapSummary;
            $profile   = RoleProfile::where(['organization_id' => $order->organization_id, 'job_position_id' => $summary->job_position_id, 'status' => RoleProfileStatus::Active])->first()
                ?? throw new DomainException('Vị trí này không còn hồ sơ vị trí đang hiệu lực.');
            $framework = CompetencyFramework::usableBy($order->organization_id)->where('code', $profile->framework_code)->where('status', CompetencyFrameworkStatus::Active)->first()
                ?? throw new DomainException('Khung năng lực của hồ sơ vị trí chưa có phiên bản đang hiệu lực.');
            $end   = now()->addDays(self::CYCLE_DAYS)->endOfDay()->startOfSecond();
            $cycle = AppraisalCycle::make(['organization_id' => $order->organization_id, 'name' => 'Đánh giá lại sau đào tạo: ' . ($order->course_name ?? 'đơn nâng cao'), 'start_date' => now()->startOfDay(), 'end_date' => $end, 'status' => AppraisalCycleStatus::Active->value]);
            $cycle->forceFill(['training_order_id' => $order->id])->save();
            foreach ($learners as $learner) {
                app(StoreAppraisalAssignmentAction::class)->handle($cycle, StoreAppraisalAssignmentData::from([
                    'subject_person_id' => $learner->person->canonical()->id, 'assessor_person_id' => $assessorPersonId, 'role_profile_id' => $profile->id,
                    'assessment_method' => $method->value, 'framework_version_id' => $framework->id, 'due_date' => $end->toDateString(),
                ]), $learner->lines->pluck('orderCompetency.competency_id')->all());
            }
            ActivityLogger::record('appraisal', 'cycle.created_from_order', $cycle, ['actor_id' => $actor->id, 'training_order_id' => $order->id, 'assignments' => $learners->count()]);

            return $cycle;
        });
    }

    /** @return Collection<int, TrainingOrderParticipant> */
    public function eligible(TrainingOrder $order): Collection
    {
        return $order->participants()->where('status', ParticipantStatus::Completed)->with(['person', 'order', 'lines.orderCompetency'])->get()
            ->filter(fn (TrainingOrderParticipant $row) => TwinConsent::allows($row->person->canonical()->id, $order->organization_id) && $row->hasConsent() && $this->holdsPosition($order, $row->person->canonical()))->values();
    }

    /** Người gắn thêm được: đang giữ vị trí, còn đồng ý, chưa có trong đơn; kèm cấp hiện tại của từng năng lực. */
    public function candidates(TrainingOrder $order): Collection
    {
        $taken = $order->participants()->pluck('person_id');

        return $this->members($order)->with('person')->get()->map(fn (Membership $membership) => $membership->person->canonical())->unique('id')
            ->filter(fn (Person $person) => $taken->intersect($person->groupIds())->isEmpty() && TwinConsent::allows($person->id, $order->organization_id))
            ->map(fn (Person $person) => ['person' => $person, 'lines' => $order->lines->filter(fn ($line) => $line->accepts($this->currentLevel($person, $order->organization_id, $line->competency_id)))->values()])
            ->filter(fn (array $row) => $row['lines']->isNotEmpty())->sortBy('person.full_name')->values();
    }

    /** null khi chưa có kết quả hoặc kết quả cần xác minh lại; hai trường hợp đều chưa biết người này đang ở đâu. */
    private function currentLevel(Person $person, string $organizationId, string $competencyId): ?int
    {
        $snapshot = TwinStateNode::whereIn('person_id', $person->groupIds())->official()->consented()->where('organization_id', $organizationId)->where('competency_id', $competencyId)->first()?->currentSnapshot;

        return $snapshot === null || $snapshot->has_invalidated_inputs ? null : $snapshot->levelValue();
    }

    private function holdsPosition(TrainingOrder $order, Person $person): bool
    {
        return $this->members($order)->where('person_id', $person->id)->exists();
    }

    private function members(TrainingOrder $order): Builder
    {
        return Membership::query()->where('organization_id', $order->organization_id)->where('position_id', $order->gapSummary->job_position_id)->activeNow();
    }

    private function assertNoCycle(TrainingOrder $order): void
    {
        if ($order->cycle()->exists()) {
            throw new DomainException('Đơn này đã có đợt đánh giá lại.');
        }
    }

    private function assertStatus(TrainingOrder $order, array $allowed, string $message): void
    {
        in_array($order->status, $allowed, true) || throw new DomainException($message);
    }

    private function locked(TrainingOrder $order, Closure $action): mixed
    {
        $order->isUpskilling() || throw new DomainException('Chỉ đơn đào tạo nâng cao mới có danh sách học viên.');

        return DB::transaction(function () use ($order, $action) {
            GapSummaryBuilder::lock($order->gapSummary->job_position_id);

            return $action(TrainingOrder::whereKey($order->id)->lockForUpdate()->firstOrFail());
        });
    }

    /** Nhật ký gắn với dòng học viên, không ghi mã đơn cùng mã người vào nhật ký của đơn mà cơ sở có thể đọc. */
    private function log(string $action, TrainingOrder $order, TrainingOrderParticipant $participant, User $actor): void
    {
        ActivityLogger::record('gap_analysis', "training_participant.{$action}", $participant, ['actor_id' => $actor->id, 'organization_id' => $order->organization_id, 'person_id' => $participant->person_id, 'status' => $participant->status->value]);
    }
}
