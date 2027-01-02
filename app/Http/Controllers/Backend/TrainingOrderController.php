<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ExchangeStatus;
use App\Enums\PermissionEnum as P;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\TrainingOrderType;
use App\Http\Controllers\Backend\Concerns\HandlesExchanges;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\TrainingOrderProgress;
use App\Services\TrainingOrderWriter;
use App\Services\UpskillingOverview;
use App\Support\AreaScope;
use App\Support\OrderApproval;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\GapAnalysis\Services\GapSummaryTable;

/** Doanh nghiệp đặt hàng từ nhu cầu đã xác nhận của mình; cơ sở đào tạo nhận hoặc từ chối. Sở Nội vụ chỉ xem. */
class TrainingOrderController extends Controller
{
    use HandlesExchanges;

    public function __construct(private readonly TrainingOrderWriter $writer) {}

    public function index(Request $request, TrainingOrderProgress $progress, UpskillingOverview $overview): View
    {
        $filters  = $request->validate(['period' => ['nullable', 'uuid'], 'demand' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::enum(ExchangeStatus::class)]]);
        $periods  = ReportingPeriod::orderByDesc('starts_on')->get();
        $period   = ($filters['period'] ?? null) ? $periods->firstWhere('id', $filters['period']) ?? abort(404) : $this->currentPeriod($periods);
        $canPlace = $period && $request->user()->can(P::TRAINING_ORDER_PLACE->value);
        $chosen   = $canPlace && ($filters['demand'] ?? null) ? $this->demands()->where('period_id', $period->id)->with(['jobCategory', 'ward.province'])->findOrFail($filters['demand']) : null;

        return view('backend.training-orders.index', [
            'periods'   => $periods,
            'period'    => $period,
            'status'    => $filters['status'] ?? null,
            'progress'  => $period && ! $chosen && $request->user()->can(P::TRAINING_DATA_VIEW->value) ? $progress->forPeriod($period) : null,
            'canPlace'  => $canPlace,
            'writer'    => $this->writer,
            'shortages' => $canPlace ? $this->writer->shortages($period) : [],
            'demands'   => $canPlace && ! $chosen ? $this->demands()->where('period_id', $period->id)->with(['organization:id,name', 'jobCategory', 'ward.province'])->orderByDesc('quantity')->orderBy('id')->limit(100)->get() : collect(),
            'chosen'    => $chosen,
            'approval'  => $chosen ? OrderApproval::of($chosen->organization_id) : null,
            'teachers'  => $canPlace && ! $chosen ? $this->writer->teachers($period) : [],
            'offerings' => $chosen ? $this->writer->offeringsFor($chosen)->with(['organization:id,name', 'academicMajor'])->get() : null,
            'approvalMode' => $this->organizationId() && $request->user()->can(P::TRAINING_ORDER_APPROVE->value) ? OrderApproval::of($this->organizationId()) : null,
            'overview'   => AreaScope::allOrganizations($request->user()) || $request->user()->can(P::TRAINING_ORDER_OVERSEE->value) ? $overview->build($filters['status'] ?? null) : null,
            'canUpskill' => ($own = $this->organizationId()) && $request->user()->can(P::TRAINING_ORDER_PLACE->value) && GapSummaryTable::seesRealNumbers($request->user(), $own),
            'upskilling' => $this->visible()->ofType(TrainingOrderType::Upskilling)->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->with(['organization:id,name', 'provider:id,name', 'lines', 'offering.academicMajor'])->latest()->orderBy('id')->limit(100)->get()
                ->map(fn (TrainingOrder $order) => ['order' => $order, 'may' => $this->may($order)]),
            'orders'    => $this->visible()->ofType(TrainingOrderType::Recruitment)->where('period_id', $period?->id)->when($chosen, fn ($q) => $q->where('recruitment_demand_id', $chosen->id))->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->with(['organization:id,name', 'provider:id,name', 'jobCategory:id,code,name', 'academicMajor'])->latest()->orderBy('id')->paginate(50)->withQueryString()
                ->through(fn (TrainingOrder $order) => ['order' => $order, 'may' => $this->may($order)]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'demand_id'   => ['required', 'uuid'],
            'offering_id' => ['required', 'uuid'],
            'quantity'    => ['required', 'integer', 'min:1', 'max:999999'],
            'needed_by'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'note'        => ['nullable', 'string', 'max:500'],
        ], ['offering_id.required' => 'Chọn cơ sở đào tạo.', 'quantity.*' => 'Số người phải là số nguyên từ 1 trở lên.', 'needed_by.*' => 'Ngày cần người phải từ hôm nay trở đi.', 'note.max' => 'Yêu cầu tối đa 500 ký tự.']);
        $demand = $this->demands()->findOrFail($data['demand_id']);

        return $this->attempt(fn () => $this->writer->place($demand, $data['offering_id'], (int) $data['quantity'], $data['needed_by'] ?? null, $data['note'] ?? null, $request->user()),
            OrderApproval::of($demand->organization_id) === OrderApproval::DIRECT ? 'Đã gửi đơn đặt hàng.' : 'Đã lập đơn, chờ người khác trong đơn vị duyệt.', route('backend.training-orders.index', ['period' => $demand->period_id]));
    }

    public function submit(Request $request, string $order): RedirectResponse
    {
        return $this->act($order, 'submit', fn (TrainingOrder $found) => $this->writer->submit($found, $request->user()), 'Đã gửi lại đơn.');
    }

    public function approve(Request $request, string $order): RedirectResponse
    {
        return $this->act($order, 'approve', fn (TrainingOrder $found) => $this->writer->approve($found, $request->user()), 'Đã duyệt và gửi đơn cho cơ sở đào tạo.');
    }

    public function returnToDraft(Request $request, string $order): RedirectResponse
    {
        $note = $this->note(true);

        return $this->act($order, 'approve', fn (TrainingOrder $found) => $this->writer->returnToDraft($found, $note, $request->user()), 'Đã trả đơn về cho người lập.');
    }

    public function start(Request $request, string $order): RedirectResponse
    {
        return $this->act($order, 'start', fn (TrainingOrder $found) => $this->writer->start($found, $request->user()), 'Đã ghi bắt đầu học.');
    }

    /** Đặt cách gửi đơn cho cả đơn vị; đơn đã lập giữ cách gửi lúc lập. */
    public function approvalMode(Request $request): RedirectResponse
    {
        $mode = $request->validate(['mode' => ['required', Rule::in(array_keys(OrderApproval::LABELS))]])['mode'];
        $own  = $this->organizationId() ?? abort(403);

        return $this->attempt(fn () => OrderApproval::set($own, $mode, $request->user()), 'Đã lưu cách gửi đơn.');
    }

    public function accept(Request $request, string $order): RedirectResponse
    {
        $found = $this->received($order);
        $note  = $this->note();

        return $this->attempt(fn () => $this->writer->accept($found, $note, $request->user()), 'Đã nhận đơn.');
    }

    public function reject(Request $request, string $order): RedirectResponse
    {
        $found = $this->received($order);
        $note  = $this->note(true);

        return $this->attempt(fn () => $this->writer->reject($found, $note, $request->user()), 'Đã từ chối đơn.');
    }

    public function complete(Request $request, string $order): RedirectResponse
    {
        $found   = $this->received($order);
        $trained = $request->validate(['trained_quantity' => ['required', 'integer', 'min:0']], ['trained_quantity.*' => 'Nhập số người đã đào tạo.'])['trained_quantity'];

        return $this->attempt(fn () => $this->writer->complete($found, (int) $trained, $request->user()), 'Đã ghi kết quả đào tạo.');
    }

    public function cancel(Request $request, string $order): RedirectResponse
    {
        $note = $this->note();

        return $this->act($order, 'cancel', fn (TrainingOrder $found) => $this->writer->cancel($found, $note, $request->user()), 'Đã hủy đơn.');
    }

    /** Kỳ mới nhất có đơn hoặc có nhu cầu đặt hàng được. Kỳ vừa lập còn trống không được che đơn đang chờ của kỳ trước. */
    private function currentPeriod(Collection $periods): ?ReportingPeriod
    {
        $used = $this->visible()->whereNotNull('period_id')->distinct()->pluck('period_id');
        if (request()->user()->can(P::TRAINING_ORDER_PLACE->value)) {
            $used = $used->merge($this->demands()->distinct()->pluck('period_id'));
        }

        return $periods->first(fn (ReportingPeriod $period) => $used->contains($period->id)) ?? $periods->first();
    }

    private function demands(): Builder
    {
        return RecruitmentDemand::withoutTenant()->where('status', RecruitmentDemandStatus::Confirmed)
            ->when($this->organizationId(), fn ($q, $id) => $q->where('organization_id', $id));
    }

    private function visible(): Builder
    {
        return self::visibleTo(request()->user(), $this->organizationId());
    }

    /** Người xem số liệu toàn tỉnh thấy đơn tuyển dụng đã gửi của mọi đơn vị. Đơn nâng cao thì chỉ hai bên trong đơn mở được; cấp trên và quản trị cao nhất xem qua UpskillingOverview. */
    public static function visibleTo(User $user, ?string $organizationId): Builder
    {
        return TrainingOrder::query()->when($organizationId === null, fn ($q) => $q->ofType(TrainingOrderType::Recruitment), fn ($q) => $q->where(fn ($w) => $w->where(fn ($mine) => $mine->involving($organizationId))
            ->when($user->can(P::TRAINING_DATA_VIEW->value), fn ($all) => $all->orWhere(fn ($sent) => $sent->ofType(TrainingOrderType::Recruitment)->whereNotNull('sent_at')))));
    }

    private function act(string $id, string $action, Closure $apply, string $message): RedirectResponse
    {
        $found = $this->visible()->findOrFail($id);
        abort_unless($this->may($found)[$action], 403);

        return $this->attempt(fn () => $apply($found), $message);
    }

    private function may(TrainingOrder $order): array
    {
        return $this->actions($order, P::TRAINING_ORDER_PLACE->value, P::TRAINING_ORDER_RESPOND->value, P::TRAINING_ORDER_APPROVE->value);
    }

    private function received(string $id): TrainingOrder
    {
        return TrainingOrder::whereNotNull('sent_at')->when($this->organizationId(), fn ($q, $own) => $q->where('provider_id', $own), fn ($q) => $q->ofType(TrainingOrderType::Recruitment))->findOrFail($id);
    }
}
