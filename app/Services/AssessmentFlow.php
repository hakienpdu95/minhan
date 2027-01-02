<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\ParticipantStatus;
use App\Enums\PermissionEnum as P;
use App\Enums\TrainingOrderType;
use App\Models\Person;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Support\AreaScope;
use App\Support\Navigation;
use App\Support\TwinConsent;
use App\Support\UnitPeople;
use Illuminate\Database\Eloquent\Builder;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Evidence\Enums\EvidenceVerificationStatus as Verification;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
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
        $helper  = $this->helper($user);
        $manager = Navigation::link('backend.twin.nodes.index', $user);
        $consent = Navigation::link('backend.people.index', $user);
        $order   = Navigation::link('backend.training-orders.index', $user);
        $steps   = [
            ['Đồng ý', 'Người lao động ký, cán bộ ghi phiếu', $worker ? route('backend.my-consents.index') : $consent, ['backend.my-consents.*', 'backend.people.*', 'backend.paper-consents.*'],
                fn () => $worker && ($mine = $this->ownConsent($user, $own)) && ($mine[0]['todo'] || ! $consent) ? $mine : ($manager || $consent ? $this->missingConsents($own, $consent !== null) : [])],
            ['Nộp minh chứng', 'Người lao động làm', $worker || $helper ? route('backend.evidences.index') : null, 'backend.evidences.*', fn () => $worker || $helper ? $this->evidences($user, $worker) : []],
            ['Xác minh', 'Chuyên gia làm', $verify = Navigation::link('backend.evidence-verifications.index', $user), 'backend.evidence-verifications.*', fn () => $verify ? $this->verifications($user) : []],
            ['Đợt đánh giá', 'Quản lý làm', $cycles = Navigation::link('backend.appraisal-cycles.index', $user), 'backend.appraisal-cycles.*', fn () => $cycles ? $this->cycles($own) : []],
            ['Chấm phiếu', 'Người được giao làm', Navigation::link('backend.appraisal-forms.index', $user), 'backend.appraisal-forms.*', fn () => $this->forms($user)],
            ['Bản sao số', 'Quản lý làm', $manager ?? Navigation::link('backend.twin.my', $user), 'backend.twin.*', fn () => $manager ? $this->results($own) : ($worker ? $this->ownResults($user) : [])],
            ['Tổng hợp khoảng cách', 'Quản lý làm', $gaps = Navigation::link('backend.gap-summaries.index', $user), 'backend.gap-summaries.*', fn () => $gaps ? $this->summaries($own) : []],
            ['Đặt đào tạo', 'Quản lý làm', $order, 'backend.training-orders.*', fn () => $order && $gaps ? $this->trainingOrders($user, $own) : []],
        ];

        return array_map(function (array $step) use ($all, $own) {
            [$label, $who, $url, $pattern, $describe] = $step;
            $first = $all || $own === '' ? null : ($describe()[0] ?? null); // việc gấp nhất đứng đầu

            return ['label' => $label, 'url' => $url, 'active' => request()->routeIs($pattern), 'hint' => $first['hint'] ?? null, 'todo' => $first['todo'] ?? false, 'who' => $who];
        }, $steps);
    }

    /**
     * Việc đang chờ chính người này trong quy trình đánh giá, cho mục "Cần xử lý" ở trang chủ. Mỗi việc dẫn thẳng tới danh sách đã lọc, hoặc tới
     * đúng bản ghi khi chỉ có một. Người kiêm nhiều vai thấy việc của mọi vai. Người xem mọi đơn vị không có việc ở đây, cùng lý do với thanh quy trình.
     *
     * @return list<array{step: string, title: string, url: string, late: bool}>
     */
    public function todos(User $user): array
    {
        $own = (string) $user->organization_id;
        if (! config('navigation.show_phase_two') || $own === '' || AreaScope::allOrganizations($user)) {
            return [];
        }
        $worker = $this->has($user, P::EVIDENCE_CRUD);
        $agreed = $worker && ! $this->ownConsent($user, $own)[0]['todo'];
        $can    = fn (string $route) => Navigation::link($route, $user) !== null;
        $gaps   = $can('backend.gap-summaries.index');
        $steps  = [
            'Đồng ý'               => [...($worker ? $this->ownConsent($user, $own) : []), ...($can('backend.people.index') ? $this->missingConsents($own, true) : [])],
            'Nộp minh chứng'       => $agreed || (! $worker && $this->helper($user)) ? $this->evidences($user, $worker) : [], // chưa đồng ý thì chưa nộp được
            'Xác minh'             => $can('backend.evidence-verifications.index') ? $this->verifications($user) : [],
            'Đợt đánh giá'         => $can('backend.appraisal-cycles.index') ? $this->cycles($own) : [],
            'Chấm phiếu'           => $this->forms($user),
            'Bản sao số'           => $can('backend.twin.nodes.index') ? $this->results($own) : [],
            'Tổng hợp khoảng cách' => $gaps ? $this->summaries($own) : [],
            'Đặt đào tạo'          => $gaps && $can('backend.training-orders.index') ? $this->trainingOrders($user, $own) : [],
        ];

        return collect($steps)->flatMap(fn (array $items, string $step) => collect($items)->where('todo', true)
            ->map(fn (array $item) => ['step' => $step, 'title' => $item['title'], 'url' => $item['url'], 'late' => $item['late']]))->values()->all();
    }

    private function ownConsent(User $user, string $own): array
    {
        return [$user->person && TwinConsent::allows($user->person->id, $own)
            ? $this->note('Đã đồng ý')
            : $this->todo('Bạn chưa đồng ý', 'Bạn chưa đồng ý cho đơn vị dùng thông tin năng lực', route('backend.my-consents.index'))];
    }

    /** Người đang giữ vị trí mà chưa đồng ý: không chấm, không tổng hợp được. Chỉ là việc của người ghi được phiếu. */
    private function missingConsents(string $own, bool $mayRecord): array
    {
        $missing = TwinConsent::missingHolders($own)->count();
        $hint    = $this->count($missing, 'người chưa đồng ý');

        return [match (true) {
            $missing === 0 => $this->note('Mọi người đã đồng ý'),
            $mayRecord     => $this->todo($hint, "{$hint} dùng thông tin năng lực", route('backend.people.index', ['state' => UnitPeople::NO_CONSENT])),
            default        => $this->note($hint),
        }];
    }

    private function evidences(User $user, bool $worker): array
    {
        $mine   = fn () => Evidence::query()->whereIn('person_id', Person::groupOf($user->person?->id));
        $asked  = Evidence::query()->handledBy($user)->needsReply(); // gồm cả minh chứng mình nộp thay
        $broken = Evidence::query()->needsResubmit($user);
        $total  = $mine()->count();

        return array_values(array_filter([
            $this->pending($asked, 'cần bổ sung', 'minh chứng được hỏi thêm, cần bạn trả lời', 'backend.evidences.show', route('backend.evidences.index', ['need' => 'reply'])),
            $this->pending($broken, 'cần nộp lại', 'minh chứng cần nộp lại', 'backend.evidences.show', route('backend.evidences.index', ['need' => 'resubmit'])),
            $total || ! $worker ? $this->note($total ? $this->count($total, 'minh chứng') : 'Nộp thay người lao động') : $this->todo('Chưa nộp', 'Bạn chưa nộp minh chứng nào', route('backend.evidences.create')),
        ]));
    }

    /** Không tính minh chứng của chính mình hoặc do mình nộp thay: người khác phải xác minh. */
    private function verifications(User $user): array
    {
        $waiting = Evidence::query()->visibleTo($user)->whereHas('verification', fn ($q) => $q->where('verification_status', Verification::Pending))
            ->where(fn ($q) => $q->whereNull('submitted_by')->orWhere('submitted_by', '!=', $user->id))->whereNotIn('person_id', Person::groupOf($user->person?->id));

        return [$this->pending($waiting, 'chờ xác minh', 'minh chứng chờ bạn xác minh', 'backend.evidences.show', route('backend.evidence-verifications.index')) ?? $this->note('Không có gì chờ')];
    }

    private function cycles(string $own): array
    {
        $cycles  = fn () => AppraisalCycle::where('organization_id', $own)->where('status', '!=', AppraisalCycleStatus::Cancelled);
        $waiting = AppraisalForm::where('status', AppraisalFormStatus::Submitted)->whereHas('assignment.cycle', fn ($q) => $q->where('organization_id', $own)->where('status', '!=', AppraisalCycleStatus::Cancelled))->count();
        $holding = $cycles()->whereHas('assignments.form', fn ($q) => $q->where('status', AppraisalFormStatus::Submitted))->limit(2)->pluck('id');
        $active  = $cycles()->where('status', AppraisalCycleStatus::Active)->count();

        return array_values(array_filter([
            $waiting ? $this->todo($this->count($waiting, 'phiếu chờ chốt'), $this->count($waiting, 'phiếu đã chấm xong, chờ bạn chốt'),
                $holding->count() === 1 ? route('backend.appraisal-cycles.edit', $holding[0]) : route('backend.appraisal-cycles.index', ['status' => AppraisalCycleStatus::Active->value])) : null,
            $this->pending($cycles()->where('status', AppraisalCycleStatus::Planning), 'đợt chưa giao việc', 'đợt đánh giá chưa giao việc cho ai', 'backend.appraisal-cycles.edit',
                route('backend.appraisal-cycles.index', ['status' => AppraisalCycleStatus::Planning->value])),
            match (true) {
                $active > 0          => $this->note($this->count($active, 'đợt đang chấm')),
                $cycles()->exists() => $this->note('Không có đợt đang chấm'),
                default              => $this->todo('Chưa có đợt nào', 'Chưa có đợt đánh giá nào', route('backend.appraisal-cycles.index')),
            },
        ]));
    }

    private function forms(User $user): array
    {
        $open = fn () => AppraisalForm::where('status', AppraisalFormStatus::Draft)->whereHas('assignment', fn (Builder $q) => $q->consented()
            ->whereIn('assessor_person_id', Person::groupOf($user->person?->id))->whereHas('cycle', fn ($c) => $c->where('status', '!=', AppraisalCycleStatus::Cancelled)));
        $late = $open()->whereHas('assignment', fn ($q) => $q->where('due_date', '<', today()));
        $list = route('backend.appraisal-forms.index', ['st' => AppraisalFormStatus::Draft->value]);

        return [$this->pending($late, 'phiếu quá hạn', 'phiếu quá hạn chấm', 'backend.appraisal-forms.show', $list, late: true)
            ?? $this->pending($open(), 'phiếu cần chấm', 'phiếu chờ bạn chấm', 'backend.appraisal-forms.show', $list) ?? $this->note('Không có phiếu chờ')];
    }

    private function results(string $own): array
    {
        $people  = fn (Builder $nodes) => (int) $nodes->join('persons as holder', 'holder.id', '=', 'twin_state_nodes.person_id')->toBase()->selectRaw('COUNT(DISTINCT COALESCE(holder.merged_into_person_id, holder.id)) n')->value('n');
        $expired = $people(TwinStateNode::query()->visibleIn($own)->whereHas('currentSnapshot', fn ($q) => $q->where('has_invalidated_inputs', true)));
        if ($expired) {
            return [$this->todo($this->count($expired, 'người cần chấm lại'), $this->count($expired, 'người cần chấm lại vì căn cứ hết hiệu lực'), route('backend.twin.nodes.index', ['recheck' => 1]))];
        }
        $total = $people(TwinStateNode::query()->visibleIn($own));

        return [$this->note($total ? $this->count($total, 'người có kết quả') : 'Chưa có kết quả')];
    }

    private function ownResults(User $user): array
    {
        $total = TwinStateNode::query()->official()->whereIn('twin_state_nodes.person_id', Person::groupOf($user->person?->id))->whereNotNull('current_snapshot_id')->count();

        return [$this->note($total ? $this->count($total, 'năng lực có kết quả') : 'Chưa có kết quả')];
    }

    private function summaries(string $own): array
    {
        $index  = route('backend.gap-summaries.index');
        $drafts = $this->pending(GapSummary::where('organization_id', $own)->where('status', GapSummary::DRAFT), 'bản chờ chốt', 'bản tổng hợp khoảng cách chờ bạn chốt', 'backend.gap-summaries.show', $index);
        $current = GapSummary::where('organization_id', $own)->where('status', GapSummary::FINALIZED)->orderByDesc('version_no')->get()->unique('job_position_id');
        if ($current->isEmpty()) {
            $rest = TwinStateNode::query()->visibleIn($own)->exists() ? $this->todo('Chưa lập bản nào', 'Đã có kết quả đánh giá, chưa lập bản tổng hợp khoảng cách', $index) : $this->note('Chưa lập bản nào');

            return $drafts ? [$drafts] : [$rest];
        }
        $stale = $current->count() > self::STALE_CHECK_LIMIT ? 0 : $current->filter(fn (GapSummary $summary) => $this->orders->staleReason($summary) !== null)->count();

        return array_values(array_filter([$drafts, $stale
            ? $this->todo($this->count($stale, 'vị trí cần lập lại'), $this->count($stale, 'vị trí cần lập lại bản tổng hợp khoảng cách'), $index)
            : $this->note($this->count($current->count(), 'vị trí đã chốt'))]));
    }

    private function trainingOrders(User $user, string $own): array
    {
        $orders  = fn () => TrainingOrder::query()->where('training_orders.organization_id', $own)->ofType(TrainingOrderType::Upskilling);
        $list    = fn (ExchangeStatus $status) => route('backend.training-orders.index', ['status' => $status->value]);
        $open    = $orders()->whereIn('status', ExchangeStatus::OPEN)->count();

        return array_values(array_filter([
            $this->has($user, P::TRAINING_ORDER_APPROVE) ? $this->pending($orders()->where('status', ExchangeStatus::PendingApproval)->where('sent_by', '!=', $user->id),
                'đơn chờ duyệt', 'đơn đào tạo nâng cao chờ bạn duyệt', 'backend.training-orders.show', $list(ExchangeStatus::PendingApproval)) : null,
            ...$this->ordersToReassess($orders()),
            $this->note($open ? $this->count($open, 'đơn đang mở') : 'Không có đơn đang mở'),
        ]));
    }

    /** Mỗi đơn một việc, mở thẳng biểu mẫu lập đợt của đúng đơn đó. @return list<array> */
    private function ordersToReassess(Builder $orders): array
    {
        $done = $orders->where('status', ExchangeStatus::Completed)->whereDoesntHave('cycle')->whereHas('participants', fn ($q) => $q->where('status', ParticipantStatus::Completed))->oldest()->get(['id', 'course_name']);

        return $done->map(fn (TrainingOrder $order) => $this->todo($this->count($done->count(), 'đơn cần đánh giá lại'), 'Đơn đã hoàn thành cần lập đợt đánh giá lại' . ($order->course_name ? ": {$order->course_name}" : ''),
            route('backend.training-orders.show', $order) . '#danh-gia-lai'))->all();
    }

    /** Việc tính theo bản ghi: không có thì null, chỉ một thì mở thẳng bản ghi đó, nhiều thì mở danh sách đã lọc. */
    private function pending(Builder $query, string $unit, string $title, string $route, string $list, bool $late = false): ?array
    {
        $n = $query->count();

        return $n === 0 ? null : $this->todo($this->count($n, $unit), $this->count($n, $title), $n === 1 ? route($route, $query->value($query->getModel()->getQualifiedKeyName())) : $list, $late);
    }

    private function todo(string $hint, string $title, string $url, bool $late = false): array
    {
        return ['hint' => $hint, 'todo' => true, 'title' => $title, 'url' => $url, 'late' => $late];
    }

    private function note(string $hint): array
    {
        return ['hint' => $hint, 'todo' => false];
    }

    /** Được nộp minh chứng thay người khác trong đơn vị. */
    private function helper(User $user): bool
    {
        return $this->has($user, P::EVIDENCE_SUBMIT_FOR) && EvidenceSubmissionPolicy::staffMaySubmit($user);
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
