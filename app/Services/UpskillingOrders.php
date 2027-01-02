<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\ParticipantStatus;
use App\Enums\TrainingDataStatus;
use App\Models\Membership;
use App\Models\Person;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\TrainingOrderCompetency;
use App\Models\TrainingOrderParticipantLine;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;

/**
 * Hạn mức và khóa học của đơn đào tạo nâng cao. Hạn mức mỗi năng lực là số người dưới mục tiêu trong bản tổng hợp hiện hành, trừ đơn đang mở
 * và phần đã học xong sau mốc chốt mà chưa đánh giá lại. Đơn xong trước mốc chốt không trừ nữa: bản tổng hợp mới đã đếm lại những người đó.
 */
class UpskillingOrders
{
    /**
     * @return array<string, array{needs: int, open: int, trained: int, left: int}> theo mã năng lực
     */
    public function quotas(GapSummary $summary, ?TrainingOrder $except = null): array
    {
        $lines = TrainingOrderCompetency::with('order')->whereHas('order', fn ($q) => $q->whereIn('gap_summary_id', $this->chain($summary))->when($except, fn ($w) => $w->whereKeyNot($except->id))
            ->where(fn ($w) => $w->whereIn('status', ExchangeStatus::OPEN)->orWhere(fn ($c) => $c->where('status', ExchangeStatus::Completed)->where('completed_at', '>=', $summary->finalized_at))))->get()->groupBy('competency_id');

        return $summary->items()->get()->mapWithKeys(function ($item) use ($lines) {
            [$open, $done] = ($lines[$item->competency_id] ?? collect())->partition(fn (TrainingOrderCompetency $line) => $line->order->status !== ExchangeStatus::Completed);
            $needs   = $item->needsTraining();
            $trained = $done->sum(fn (TrainingOrderCompetency $line) => max(0, min($line->quantity, (int) $line->order->trained_quantity) - $this->reassessed($line)));

            return [$item->competency_id => ['needs' => $needs, 'open' => (int) $open->sum('quantity'), 'trained' => (int) $trained, 'left' => max(0, $needs - $open->sum('quantity') - $trained)]];
        })->all();
    }

    /** Số học viên của dòng này đã có kết quả chấm sau khi học xong. Bản chụp quay về kết quả cũ sau khi hủy phiếu thì không tính. */
    private function reassessed(TrainingOrderCompetency $line): int
    {
        return $line->participantLines()->whereHas('participant', fn ($q) => $q->where('status', ParticipantStatus::Completed))->with('participant')->get()
            ->filter(fn (TrainingOrderParticipantLine $row) => TwinStateNode::whereIn('person_id', Person::groupOf($row->participant->person_id))->where('organization_id', $line->order->organization_id)->where('competency_id', $line->competency_id)
                ->whereHas('currentSnapshot.inputs.criterionResult.form', fn ($q) => $q->where('status', AppraisalFormStatus::Completed)->where('submitted_at', '>=', $line->order->completed_at))->exists())->count();
    }

    /**
     * Vì sao bản tổng hợp không còn đúng hiện trạng; null là còn dùng được. Trần của bản cũ là số tĩnh, còn học viên đã đánh giá lại thì thôi bị
     * trừ, nên đặt tiếp theo bản cũ sẽ đặt thừa. Chỉ chặn đơn mới, đơn đã lập vẫn đi tiếp.
     */
    public function staleReason(GapSummary $summary): ?string
    {
        $profile = RoleProfile::where(['organization_id' => $summary->organization_id, 'job_position_id' => $summary->job_position_id, 'status' => RoleProfileStatus::Active])->value('id');
        if ($profile !== $summary->role_profile_id) {
            return 'Hồ sơ vị trí đã đổi phiên bản hoặc hết hiệu lực từ lúc chốt bản này.';
        }
        $people = Membership::where('organization_id', $summary->organization_id)->where('position_id', $summary->job_position_id)->activeNow()->with('person')->get()
            ->flatMap(fn (Membership $membership) => $membership->person->canonical()->groupIds())->unique();
        $newer = TwinSnapshot::where('created_at', '>', $summary->finalized_at)->whereHas('stateNode', fn ($q) => $q->official()->consented()->whereIn('twin_state_nodes.person_id', $people)
            ->where('twin_state_nodes.organization_id', $summary->organization_id)->whereIn('twin_state_nodes.competency_id', $summary->items()->select('competency_id')))->exists();

        return $newer ? 'Đã có kết quả đánh giá mới hơn bản này.' : null;
    }

    public function assertFresh(GapSummary $summary): void
    {
        if ($reason = $this->staleReason($summary)) {
            throw new DomainException("{$reason} Lập và chốt bản tổng hợp mới rồi đặt đơn.");
        }
    }

    /** @param  list<array{competency_id: string, from_level: int, to_level: int, quantity: int}>  $lines */
    public function assertFits(GapSummary $summary, int $quantity, array $lines, ?TrainingOrder $except = null): void
    {
        $summary->isCurrent() || throw new DomainException('Chỉ đặt đơn theo bản tổng hợp đã chốt mới nhất của vị trí.');
        $lines !== [] || throw new DomainException('Chọn ít nhất một năng lực cần học.');
        if (count(array_unique(array_column($lines, 'competency_id'))) !== count($lines)) {
            throw new DomainException('Mỗi năng lực chỉ ghi một dòng.');
        }
        $quotas = $this->quotas($summary, $except);
        $items  = $summary->items()->with('levels')->get()->keyBy('competency_id');
        foreach ($lines as $line) {
            $item = $items[$line['competency_id']] ?? throw new DomainException('Có năng lực không nằm trong bản tổng hợp.');
            [$name, $from, $to, $count] = [$item->competency_label, $line['from_level'], $line['to_level'], $line['quantity']];
            if ($from < 0 || $from >= $to || $to > $item->target_level) {
                throw new DomainException("{$name}: cấp bắt đầu phải thấp hơn cấp cần đạt, và cấp cần đạt không quá mục tiêu " . TrainingOrderCompetency::levelLabel($item->target_level) . '.');
            }
            if ($count < 1) {
                throw new DomainException("{$name}: số người phải từ 1 trở lên.");
            }
            $within = collect($item->levelCounts())->filter(fn ($people, $level) => $level >= $from && $level < $to)->sum();
            if ($count > $within) {
                throw new DomainException("{$name}: chỉ có {$within} người đang ở khoảng cấp này.");
            }
            if ($count > $quotas[$item->competency_id]['left']) {
                throw new DomainException("{$name}: chỉ còn đặt được {$quotas[$item->competency_id]['left']} người.");
            }
        }
        $counts = array_column($lines, 'quantity');
        if ($quantity < max($counts) || $quantity > array_sum($counts)) {
            throw new DomainException('Số người của đơn phải từ ' . max($counts) . ' (năng lực đông nhất) đến ' . array_sum($counts) . ' (mỗi người học một năng lực).');
        }
        if ($quantity > $summary->people_count) {
            throw new DomainException('Số người của đơn vượt số người trong bản tổng hợp.');
        }
    }

    /** Kiểm tra lại một đơn đã lập, theo bản tổng hợp mới nhất. */
    public function assertOrderFits(TrainingOrder $order): void
    {
        $summary = GapSummary::current($order->organization_id, $order->gapSummary->job_position_id);
        $lines   = $this->linesOf($order);
        $this->assertFits($summary, $order->quantity, $lines, $order);
        $this->offeringFor($summary, $order->training_offering_id, $lines);
    }

    /**
     * Khóa để chọn: đã xác nhận, của cơ sở khác, cùng là dữ liệu mẫu hoặc cùng là thật; mỗi ngành của mỗi cơ sở lấy lần khai mới nhất.
     *
     * @return Collection<int, TrainingOffering>
     */
    public function courses(GapSummary $summary): Collection
    {
        return TrainingOffering::withoutTenant()->where('organization_id', '!=', $summary->organization_id)->where('status', TrainingDataStatus::Confirmed)
            ->whereHas('organization', fn ($q) => $q->where('is_synthetic', $summary->is_synthetic))
            ->with(['organization:id,name,is_synthetic', 'academicMajor', 'period:id,starts_on', 'competencies' => fn ($q) => $q->where('framework_version_id', $summary->framework_version_id)->with('competency:id,code,name')])
            ->get()->sortByDesc('period.starts_on')->unique(fn (TrainingOffering $offering) => "{$offering->organization_id}|{$offering->academic_major_id}")
            ->sortBy(fn (TrainingOffering $offering) => "{$offering->organization->name}|{$offering->academicMajor->name}")->values();
    }

    /**
     * Vì sao khóa không dùng được cho các dòng này; rỗng là khớp.
     *
     * @param  list<array{competency_id: string, from_level: int, to_level: int}>  $lines
     * @return list<string>
     */
    public function blockers(TrainingOffering $offering, array $lines, string $frameworkVersionId): array
    {
        $taught = $offering->competencies->where('framework_version_id', $frameworkVersionId)->keyBy('competency_id');
        if ($taught->isEmpty()) {
            return ['Khóa chưa khai năng lực đầu ra theo khung này.'];
        }
        $reasons = [];
        foreach ($lines as $line) {
            $row = $taught[$line['competency_id']] ?? null;
            if ($row === null) {
                $reasons[] = 'Không dạy ' . ($line['competency_label'] ?? 'một năng lực đang cần') . '.';
            } elseif (! $row->covers($line['from_level'], $line['to_level'])) {
                $reasons[] = "{$row->competency->code}: khóa dạy từ " . TrainingOrderCompetency::levelLabel($row->entry_level) . ' tới ' . TrainingOrderCompetency::levelLabel($row->exit_level) . ', đơn cần từ ' . TrainingOrderCompetency::levelLabel($line['from_level']) . ' tới ' . TrainingOrderCompetency::levelLabel($line['to_level']) . '.';
            }
        }

        return $reasons;
    }

    public function offeringFor(GapSummary $summary, string $offeringId, array $lines): TrainingOffering
    {
        $offering = $this->courses($summary)->firstWhere('id', $offeringId) ?? throw new DomainException('Khóa học này chưa được xác nhận, hoặc không dành cho đơn vị của bạn.');
        if ($reasons = $this->blockers($offering, $lines, $summary->framework_version_id)) {
            throw new DomainException('Khóa học không khớp: ' . implode(' ', $reasons));
        }

        return $offering;
    }

    /** Lúc cơ sở nhận đơn: kiểm tra lần cuối rồi chép tên khóa và cấp vào, ra. Cơ sở không được biết số người của đơn vị nên chỉ báo chung. */
    public function snapshotCourse(TrainingOrder $order): void
    {
        try {
            $this->assertOrderFits($order);
        } catch (DomainException) {
            throw new DomainException('Đơn không còn khớp với khóa học hoặc với nhu cầu của đơn vị đặt hàng. Hãy từ chối để họ gửi lại.');
        }
        $offering = $order->offering()->with(['academicMajor', 'competencies'])->firstOrFail();
        foreach ($order->lines as $line) {
            $row = $offering->competencies->firstWhere(fn ($item) => $item->competency_id === $line->competency_id && $item->framework_version_id === $line->framework_version_id);
            $line->forceFill(['entry_level' => $row->entry_level, 'exit_level' => $row->exit_level])->save();
        }
        $order->forceFill(['course_name' => $offering->academicMajor->name]);
    }

    /** @return list<array{competency_id: string, from_level: int, to_level: int, quantity: int, competency_label: string}> */
    public function linesOf(TrainingOrder $order): array
    {
        return $order->lines()->get()->map->only(['competency_id', 'from_level', 'to_level', 'quantity', 'competency_label'])->all();
    }

    private function chain(GapSummary $summary): Builder
    {
        return GapSummary::chain($summary->organization_id, $summary->job_position_id)->select('id');
    }
}
