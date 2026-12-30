<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ExchangeStatus;
use App\Enums\PermissionEnum as P;
use App\Enums\RecruitmentDemandStatus;
use App\Http\Controllers\Backend\Concerns\HandlesExchanges;
use App\Http\Controllers\Controller;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrder;
use App\Services\TrainingOrderProgress;
use App\Services\TrainingOrderWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Doanh nghiệp đặt hàng từ nhu cầu đã xác nhận của mình; cơ sở đào tạo nhận hoặc từ chối. Sở Nội vụ chỉ xem. */
class TrainingOrderController extends Controller
{
    use HandlesExchanges;

    public function __construct(private readonly TrainingOrderWriter $writer) {}

    public function index(Request $request, TrainingOrderProgress $progress): View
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
            'progress'  => $period && $request->user()->can(P::TRAINING_DATA_VIEW->value) ? $progress->forPeriod($period) : null,
            'canPlace'  => $canPlace,
            'writer'    => $this->writer,
            'shortages' => $canPlace ? $this->writer->shortages($period) : [],
            'demands'   => $canPlace ? $this->demands()->where('period_id', $period->id)->with(['organization:id,name', 'jobCategory', 'ward.province'])->orderByDesc('quantity')->orderBy('id')->limit(100)->get() : collect(),
            'chosen'    => $chosen,
            'offerings' => $chosen ? $this->writer->offeringsFor($chosen)->with(['organization:id,name', 'academicMajor'])->get() : null,
            'orders'    => $this->visible()->where('period_id', $period?->id)->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
                ->with(['organization:id,name', 'provider:id,name', 'jobCategory:id,code,name', 'academicMajor'])->latest()->orderBy('id')->paginate(50)->withQueryString()
                ->through(fn (TrainingOrder $order) => ['order' => $order, 'may' => $this->actions($order, P::TRAINING_ORDER_PLACE->value, P::TRAINING_ORDER_RESPOND->value)]),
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
            'Đã gửi đơn đặt hàng.', route('backend.training-orders.index', ['period' => $demand->period_id]));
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
        $found = $this->visible()->findOrFail($order);
        abort_unless($this->actions($found, P::TRAINING_ORDER_PLACE->value, P::TRAINING_ORDER_RESPOND->value)['cancel'], 403);
        $note = $this->note();

        return $this->attempt(fn () => $this->writer->cancel($found, $note, $request->user()), 'Đã hủy đơn.');
    }

    /** Kỳ mới nhất có đơn hoặc có nhu cầu đặt hàng được. Kỳ vừa lập còn trống không được che đơn đang chờ của kỳ trước. */
    private function currentPeriod(Collection $periods): ?ReportingPeriod
    {
        $used = $this->visible()->distinct()->pluck('period_id');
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
        return TrainingOrder::involving(request()->user()->can(P::TRAINING_DATA_VIEW->value) ? null : $this->organizationId());
    }

    private function received(string $id): TrainingOrder
    {
        return TrainingOrder::query()->when($this->organizationId(), fn ($q, $own) => $q->where('provider_id', $own))->findOrFail($id);
    }
}
