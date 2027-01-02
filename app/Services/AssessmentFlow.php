<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\ParticipantStatus;
use App\Enums\PermissionEnum as P;
use App\Enums\TrainingOrderType;
use App\Models\Membership;
use App\Models\Person;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Support\AreaScope;
use App\Support\Navigation;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus as Verification;
use Modules\Evidence\Models\Evidence;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\Twin\Models\TwinStateNode;

/**
 * Thanh quy trình đầu các trang đánh giá năng lực: mỗi bước còn việc gì cho người đang xem, ai làm. Số đếm theo đúng phạm vi của trang mà bước
 * đó dẫn tới; bước của người khác thì không có số, trừ số người chưa đồng ý vì thiếu đồng ý là mọi bước sau đều tắc.
 * Người xem mọi đơn vị không có số: dữ liệu của từng người phải nêu lý do mới mở được.
 */
class AssessmentFlow
{
    /** Kiểm bản tổng hợp đã cũ tốn vài truy vấn mỗi vị trí; đơn vị nhiều vị trí hơn thì xem ở trang Tổng hợp khoảng cách. */
    private const STALE_CHECK_LIMIT = 10;

    public function __construct(private readonly UpskillingOrders $orders) {}

    /** @return list<array{label: string, url: ?string, active: bool, hint: ?string, todo: bool, who: string}> */
    public function steps(User $user): array
    {
        $all     = AreaScope::allOrganizations($user);
        $own     = (string) $user->organization_id;
        $worker  = ! $all && $this->has($user, P::EVIDENCE_CRUD);
        $manager = Navigation::link('backend.twin.nodes.index', $user);
        $order   = Navigation::link('backend.training-orders.index', $user);
        $steps   = [
            ['Đồng ý', 'Người lao động', $worker ? route('backend.my-consents.index') : null, 'backend.my-consents.*',
                fn () => $worker ? $this->ownConsent($user, $own) : ($manager ? $this->missingConsents($own) : null)],
            ['Nộp minh chứng', 'Người lao động', $worker ? route('backend.evidences.index') : null, 'backend.evidences.*', fn () => $worker ? $this->evidences($user) : null],
            ['Xác minh', 'Chuyên gia', $verify = Navigation::link('backend.evidence-verifications.index', $user), 'backend.evidence-verifications.*', fn () => $verify ? $this->verifications($user) : null],
            ['Đợt đánh giá', 'Quản lý', $cycles = Navigation::link('backend.appraisal-cycles.index', $user), 'backend.appraisal-cycles.*', fn () => $cycles ? $this->cycles($own) : null],
            ['Chấm phiếu', 'Người được giao', Navigation::link('backend.appraisal-forms.index', $user), 'backend.appraisal-forms.*', fn () => $this->forms($user)],
            ['Bản sao số', 'Quản lý', $manager ?? Navigation::link('backend.twin.my', $user), 'backend.twin.*', fn () => $manager ? $this->results($own) : ($worker ? $this->ownResults($user) : null)],
            ['Tổng hợp khoảng cách', 'Quản lý', $gaps = Navigation::link('backend.gap-summaries.index', $user), 'backend.gap-summaries.*', fn () => $gaps ? $this->summaries($own) : null],
            ['Đặt đào tạo', 'Quản lý', $order, 'backend.training-orders.*', fn () => $order && $gaps ? $this->trainingOrders($user, $own) : null],
        ];

        return array_map(function (array $step) use ($all, $own) {
            [$label, $who, $url, $pattern, $describe] = $step;
            [$hint, $todo] = ($all || $own === '' ? null : $describe()) ?? [null, false];

            return ['label' => $label, 'url' => $url, 'active' => request()->routeIs($pattern), 'hint' => $hint, 'todo' => $todo, 'who' => $who];
        }, $steps);
    }

    private function ownConsent(User $user, string $own): array
    {
        return $user->person && TwinConsent::allows($user->person->id, $own) ? ['Đã đồng ý', false] : ['Bạn chưa đồng ý', true];
    }

    /** Người đang giữ vị trí mà chưa đồng ý: không chấm, không tổng hợp được. */
    private function missingConsents(string $own): array
    {
        $holders = fn () => Membership::query()->where('memberships.organization_id', $own)->whereNotNull('position_id')->activeNow();
        $missing = $holders()->distinct()->count('person_id') - TwinConsent::limit($holders(), 'memberships.person_id', 'memberships.organization_id')->distinct()->count('person_id');

        return [$missing ? $this->count($missing, 'người chưa đồng ý') : 'Mọi người đã đồng ý', false];
    }

    private function evidences(User $user): array
    {
        $mine   = fn () => Evidence::query()->whereIn('person_id', Person::groupOf($user->person?->id));
        $asked  = $mine()->whereHas('clarificationRequests', fn ($q) => $q->where('status', ClarificationRequestStatus::Open))->count();
        // Tự mình thu hồi là quyết định của mình, không phải việc còn nợ.
        $broken = $mine()->whereDoesntHave('resubmissions')->whereHas('verification', fn ($q) => $q->whereIn('verification_status', [Verification::Rejected, Verification::Expired, Verification::Revoked]))
            ->whereDoesntHave('stateTransitions', fn ($q) => $q->where('to_status', Verification::Revoked)->where('transitioned_by', $user->id))->count();
        $total  = $mine()->count();

        return match (true) {
            $asked > 0  => [$this->count($asked, 'cần bổ sung'), true],
            $broken > 0 => [$this->count($broken, 'cần nộp lại'), true],
            default     => [$total ? $this->count($total, 'minh chứng') : 'Chưa nộp', $total === 0],
        };
    }

    /** Không tính minh chứng của chính mình hoặc do mình nộp thay: người khác phải xác minh. */
    private function verifications(User $user): array
    {
        $waiting = Evidence::query()->visibleTo($user)->whereHas('verification', fn ($q) => $q->where('verification_status', Verification::Pending))
            ->where(fn ($q) => $q->whereNull('submitted_by')->orWhere('submitted_by', '!=', $user->id))->whereNotIn('person_id', Person::groupOf($user->person?->id))->count();

        return $waiting ? [$this->count($waiting, 'chờ xác minh'), true] : ['Không có gì chờ', false];
    }

    private function cycles(string $own): array
    {
        $cycles  = fn () => AppraisalCycle::where('organization_id', $own)->where('status', '!=', AppraisalCycleStatus::Cancelled);
        $waiting = AppraisalForm::where('status', AppraisalFormStatus::Submitted)->whereHas('assignment.cycle', fn ($q) => $q->where('organization_id', $own)->where('status', '!=', AppraisalCycleStatus::Cancelled))->count();
        $empty   = $cycles()->where('status', AppraisalCycleStatus::Planning)->count();
        $active  = $cycles()->where('status', AppraisalCycleStatus::Active)->count();

        return match (true) {
            $waiting > 0 => [$this->count($waiting, 'phiếu chờ chốt'), true],
            $empty > 0   => [$this->count($empty, 'đợt chưa giao việc'), true],
            $active > 0  => [$this->count($active, 'đợt đang chấm'), false],
            default      => $cycles()->exists() ? ['Không có đợt đang chấm', false] : ['Chưa có đợt nào', true],
        };
    }

    private function forms(User $user): array
    {
        $open = fn () => AppraisalForm::where('status', AppraisalFormStatus::Draft)->whereHas('assignment', fn (Builder $q) => $q->consented()
            ->whereIn('assessor_person_id', Person::groupOf($user->person?->id))->whereHas('cycle', fn ($c) => $c->where('status', '!=', AppraisalCycleStatus::Cancelled)));
        $late = $open()->whereHas('assignment', fn ($q) => $q->where('due_date', '<', today()))->count();
        $left = $late ?: $open()->count();

        return $left ? [$this->count($left, $late ? 'phiếu quá hạn' : 'phiếu cần chấm'), true] : ['Không có phiếu chờ', false];
    }

    private function results(string $own): array
    {
        $people  = fn (Builder $nodes) => $nodes->join('persons as holder', 'holder.id', '=', 'twin_state_nodes.person_id')->toBase()->selectRaw('COUNT(DISTINCT COALESCE(holder.merged_into_person_id, holder.id)) n')->value('n');
        $expired = (int) $people(TwinStateNode::query()->visibleIn($own)->whereHas('currentSnapshot', fn ($q) => $q->where('has_invalidated_inputs', true)));
        $total   = $expired ?: (int) $people(TwinStateNode::query()->visibleIn($own));

        return $expired ? [$this->count($expired, 'người cần chấm lại'), true] : [$total ? $this->count($total, 'người có kết quả') : 'Chưa có kết quả', false];
    }

    private function ownResults(User $user): array
    {
        $total = TwinStateNode::query()->official()->whereIn('twin_state_nodes.person_id', Person::groupOf($user->person?->id))->whereNotNull('current_snapshot_id')->count();

        return [$total ? $this->count($total, 'năng lực có kết quả') : 'Chưa có kết quả', false];
    }

    private function summaries(string $own): array
    {
        $drafts = GapSummary::where('organization_id', $own)->where('status', GapSummary::DRAFT)->count();
        if ($drafts) {
            return [$this->count($drafts, 'bản chờ chốt'), true];
        }
        $current = GapSummary::where('organization_id', $own)->where('status', GapSummary::FINALIZED)->orderByDesc('version_no')->get()->unique('job_position_id');
        if ($current->isEmpty()) {
            return ['Chưa lập bản nào', TwinStateNode::query()->visibleIn($own)->exists()];
        }
        $stale = $current->count() > self::STALE_CHECK_LIMIT ? 0 : $current->filter(fn (GapSummary $summary) => $this->orders->staleReason($summary) !== null)->count();

        return $stale ? [$this->count($stale, 'vị trí cần lập lại'), true] : [$this->count($current->count(), 'vị trí đã chốt'), false];
    }

    private function trainingOrders(User $user, string $own): array
    {
        $orders  = fn () => TrainingOrder::query()->where('training_orders.organization_id', $own)->ofType(TrainingOrderType::Upskilling);
        $approve = $this->has($user, P::TRAINING_ORDER_APPROVE) ? $orders()->where('status', ExchangeStatus::PendingApproval)->where('sent_by', '!=', $user->id)->count() : 0;
        $done    = $orders()->where('status', ExchangeStatus::Completed)->whereDoesntHave('cycle')->whereHas('participants', fn ($q) => $q->where('status', ParticipantStatus::Completed))->count();
        $open    = $orders()->whereIn('status', ExchangeStatus::OPEN)->count();

        return match (true) {
            $approve > 0 => [$this->count($approve, 'đơn chờ duyệt'), true],
            $done > 0    => [$this->count($done, 'đơn cần đánh giá lại'), true],
            default      => [$open ? $this->count($open, 'đơn đang mở') : 'Không có đơn đang mở', false],
        };
    }

    /** Không dùng can(): quyền nhạy cảm bị từ chối sẽ ghi nhật ký ở mỗi lần tải trang. */
    private function has(User $user, P $permission): bool
    {
        return $user->checkPermissionTo($permission->value);
    }

    private function count(int $n, string $unit): string
    {
        return number_format($n, 0, ',', '.') . ' ' . $unit;
    }
}
