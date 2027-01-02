<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ExchangeStatus;
use App\Enums\ParticipantStatus;
use App\Enums\PermissionEnum as P;
use App\Http\Controllers\Backend\Concerns\HandlesExchanges;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\TrainingOrder;
use App\Models\TrainingOrderParticipant;
use App\Services\AssessmentNotifier;
use App\Services\OrderParticipants;
use App\Services\TrainingOrderWriter;
use App\Services\UpskillingOrders;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Services\GapSummaryTable;

/**
 * Đơn đào tạo nâng cao cho người đang làm. Đơn vị đặt hàng chọn năng lực, khóa học và gắn học viên; cơ sở đào tạo mở cùng trang chi tiết nhưng
 * chỉ nhận nội dung đơn: học viên, bản tổng hợp và cảnh báo lệch số không được đưa vào dữ liệu của trang.
 */
class UpskillingOrderController extends Controller
{
    use HandlesExchanges;

    public function __construct(private readonly UpskillingOrders $orders, private readonly OrderParticipants $participants) {}

    /** Chọn năng lực và số người trước, sau đó hệ thống chỉ ra khóa nào khớp, khóa nào không và vì sao. */
    public function create(Request $request): View|RedirectResponse
    {
        $summary = $this->summary($request->validate(['summary' => ['required', 'uuid']])['summary']);
        if (! $summary->isCurrent()) {
            return redirect()->route('backend.gap-summaries.show', $summary)->withErrors('Chỉ đặt đơn theo bản tổng hợp đã chốt mới nhất của vị trí.');
        }
        if ($this->orders->staleReason($summary) !== null) {
            return redirect()->route('backend.gap-summaries.show', $summary); // trang đó nêu lý do và có nút lập bản mới
        }
        $lines   = $this->lines($request);
        $problem = null;
        if ($lines) {
            try {
                $this->orders->assertFits($summary, max(array_column($lines, 'quantity')), $lines);
            } catch (DomainException $e) {
                $problem = $e->getMessage();
            }
        }
        $labels = $summary->items->pluck('competency_label', 'competency_id');

        return view('backend.training-orders.upskilling-create', [
            'summary' => $summary->load(['jobPosition', 'framework', 'items.levels']),
            'quotas'  => $this->orders->quotas($summary),
            'lines'   => array_column($lines, null, 'competency_id'),
            'problem' => $problem,
            'courses' => $lines && ! $problem ? $this->orders->courses($summary)->map(fn ($offering) => ['offering' => $offering,
                'blockers' => $this->orders->blockers($offering, array_map(fn ($line) => $line + ['competency_label' => $labels[$line['competency_id']] ?? null], $lines), $summary->framework_version_id)])->sortBy(fn ($row) => $row['blockers'] !== [])->values() : null,
        ]);
    }

    public function store(Request $request, TrainingOrderWriter $writer): RedirectResponse
    {
        $data = $request->validate([
            'summary'     => ['required', 'uuid'],
            'offering_id' => ['required', 'uuid'],
            'quantity'    => ['required', 'integer', 'min:1', 'max:999999'],
            'needed_by'   => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'note'        => ['nullable', 'string', 'max:500'],
        ], ['offering_id.required' => 'Chọn khóa học.', 'quantity.*' => 'Số người phải là số nguyên từ 1 trở lên.', 'needed_by.*' => 'Nhập ngày cần xong, từ hôm nay trở đi.', 'note.max' => 'Yêu cầu tối đa 500 ký tự.']);
        $summary = $this->summary($data['summary']);

        try {
            $order = $writer->placeUpskilling($summary, $data['offering_id'], (int) $data['quantity'], $this->lines($request), $data['needed_by'], $data['note'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return redirect()->route('backend.training-orders.show', $order)->with('success', $order->status === ExchangeStatus::Sent ? 'Đã gửi đơn cho cơ sở đào tạo.' : 'Đã lập đơn, chờ người khác trong đơn vị duyệt.');
    }

    public function show(Request $request, string $order): View|RedirectResponse
    {
        $found = TrainingOrderController::visibleTo($request->user(), $this->organizationId())->findOrFail($order);
        if (! $found->isUpskilling()) {
            return redirect()->route('backend.training-orders.index', ['period' => $found->period_id]);
        }
        $found->load(['organization:id,name', 'provider:id,name', 'lines', 'offering.academicMajor']);

        return view('backend.training-orders.show', [
            'order'    => $found,
            'may'      => $this->actions($found, P::TRAINING_ORDER_PLACE->value, P::TRAINING_ORDER_RESPOND->value, P::TRAINING_ORDER_APPROVE->value),
            'mine'     => $this->organizationId() === $found->organization_id,
            'learners' => $this->managesLearners($found) ? $this->learners($found) : null,
        ]);
    }

    /** Chỉ dựng cho người quản lý phát triển nhân sự của đơn vị đặt hàng. Người đã rút đồng ý chỉ còn một dòng không tên. */
    private function learners(TrainingOrder $order): array
    {
        $rows    = $order->participants()->with(['person', 'order', 'lines.orderCompetency'])->get();
        $seated  = $rows->whereNull('dropped_at')->count();
        $running = in_array($order->status, ExchangeStatus::RUNNING, true);
        $done    = $order->status === ExchangeStatus::Completed;
        $cycle   = $order->cycle;

        return [
            'rows' => $rows->map(fn (TrainingOrderParticipant $row) => $row->hasConsent() ? ['id' => $row->id, 'name' => $row->person->full_name, 'person_id' => $row->person_id, 'status' => $row->status, 'lines' => $row->lines, 'dropped' => $row->dropped_at, 'reason' => $row->dropped_reason]
                : ['id' => $row->id, 'name' => null, 'person_id' => null, 'status' => null, 'lines' => collect(), 'dropped' => $row->dropped_at, 'reason' => null]),
            'seated'     => $seated,
            'canAdd'     => $running && $seated < $order->quantity,
            'running'    => $running,
            'canGrade'   => ($running || $done) && $cycle === null,
            'candidates' => $running && $seated < $order->quantity ? $this->participants->candidates($order) : collect(),
            // Hai con số do hai bên ghi độc lập; lệch thì chỉ đơn vị đặt hàng biết.
            'mismatch'   => $done && ($count = $rows->where('status', ParticipantStatus::Completed)->count()) !== $order->trained_quantity ? $count : null,
            'cycle'      => $cycle,
            'eligible'   => $done && $cycle === null ? $this->participants->eligible($order)->count() : 0,
            'assessors'  => $done && $cycle === null ? Membership::where('organization_id', $order->organization_id)->activeNow()->whereNotIn('person_id', $rows->pluck('person_id'))->whereHas('person', fn ($q) => $q->whereNotNull('user_id'))
                ->with('person:id,full_name')->get()->pluck('person')->unique('id')->sortBy('full_name') : collect(),
        ];
    }

    public function addParticipant(Request $request, string $order): RedirectResponse
    {
        $found = $this->own($order);
        $data  = $request->validate(['person_id' => ['required', 'uuid'], 'lines' => ['required', 'array', 'max:50'], 'lines.*' => ['uuid', 'distinct']], ['person_id.*' => 'Chọn học viên.', 'lines.*' => 'Chọn ít nhất một năng lực.']);

        return $this->attempt(fn () => $this->participants->add($found, $data['person_id'], array_values($data['lines']), $request->user()), 'Đã gắn học viên.');
    }

    public function updateParticipant(Request $request, string $order, string $participant): RedirectResponse
    {
        $found  = $this->own($order);
        $data   = $request->validate(['status' => ['required', Rule::enum(ParticipantStatus::class)], 'note' => ['nullable', 'string', 'max:500']], ['note.max' => 'Lý do tối đa 500 ký tự.']);

        return $this->attempt(fn () => $this->participants->setStatus($found, $participant, ParticipantStatus::from($data['status']), $request->user(), $data['note'] ?? null), 'Đã ghi kết quả học.');
    }

    public function reassess(Request $request, string $order, AssessmentNotifier $notifier): RedirectResponse
    {
        $found = $this->own($order);
        $data  = $request->validate(['assessor_person_id' => ['required', 'uuid'], 'method' => ['required', Rule::in([AssessmentMethod::Manager->value, AssessmentMethod::Expert->value])]], ['assessor_person_id.*' => 'Chọn người chấm.', 'method.*' => 'Chọn phương pháp đánh giá.']);

        try {
            $cycle = $this->participants->reassess($found, $data['assessor_person_id'], AssessmentMethod::from($data['method']), $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        $notifier->formsAssigned($cycle->assignments()->get(), $request->user());

        return back()->with('success', "Đã lập đợt đánh giá lại với {$cycle->assignments()->count()} phiếu.");
    }

    /** @return list<array{competency_id: string, from_level: int, to_level: int, quantity: int}> chỉ gồm các dòng được chọn */
    private function lines(Request $request): array
    {
        $rows = $request->validate([
            'lines' => ['nullable', 'array', 'max:50'], 'lines.*.on' => ['nullable', 'boolean'], 'lines.*.from_level' => ['nullable', 'integer', 'between:0,4'], 'lines.*.to_level' => ['nullable', 'integer', 'between:1,5'], 'lines.*.quantity' => ['nullable', 'integer', 'between:0,999999'],
        ], ['lines.*' => 'Cấp và số người của từng năng lực phải là số hợp lệ.'])['lines'] ?? [];
        $chosen = array_filter($rows, fn ($row) => ! empty($row['on']));

        return array_map(fn ($id, $row) => ['competency_id' => (string) $id, 'from_level' => (int) ($row['from_level'] ?? 0), 'to_level' => (int) ($row['to_level'] ?? 0), 'quantity' => (int) ($row['quantity'] ?? 0)], array_keys($chosen), $chosen);
    }

    private function summary(string $id): GapSummary
    {
        $summary = GapSummary::findOrFail($id);
        abort_unless(GapSummaryTable::seesRealNumbers(request()->user(), $summary->organization_id) && request()->user()->can(P::TRAINING_ORDER_PLACE->value), 403);

        return $summary;
    }

    private function own(string $id): TrainingOrder
    {
        $order = TrainingOrder::where('organization_id', $this->organizationId() ?? abort(403))->findOrFail($id);
        abort_unless($this->managesLearners($order), 403);

        return $order;
    }

    private function managesLearners(TrainingOrder $order): bool
    {
        return $order->isUpskilling() && GapSummaryTable::seesRealNumbers(request()->user(), $order->organization_id);
    }
}
