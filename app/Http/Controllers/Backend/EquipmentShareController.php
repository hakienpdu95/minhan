<?php

namespace App\Http\Controllers\Backend;

use App\Enums\PermissionEnum as P;
use App\Enums\TrainingDataStatus;
use App\Http\Controllers\Backend\Concerns\HandlesExchanges;
use App\Http\Controllers\Controller;
use App\Models\EquipmentBooking;
use App\Models\EquipmentShare;
use App\Models\TrainingEquipment;
use App\Services\EquipmentShareWriter;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Cơ sở đào tạo cho nhau mượn thiết bị thực hành. Danh sách thiết bị cho mượn thì mọi cơ sở cùng xem; đơn mượn chỉ hai bên và Sở Nội vụ xem. */
class EquipmentShareController extends Controller
{
    use HandlesExchanges;

    public const TABS = ['catalog' => 'Thiết bị cho mượn', 'bookings' => 'Đơn mượn', 'mine' => 'Thiết bị của tôi'];

    public function __construct(private readonly EquipmentShareWriter $writer) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['tab' => ['nullable', Rule::in(array_keys(self::TABS))], 'share' => ['nullable', 'uuid'], 'q' => ['nullable', 'string', 'max:100']]);
        $manages = $request->user()->can(P::EQUIPMENT_SHARE_MANAGE->value);
        $tabs    = $manages ? self::TABS : array_diff_key(self::TABS, ['mine' => 1]);
        $tab     = isset($tabs[$filters['tab'] ?? '']) ? $filters['tab'] : 'catalog';
        $own     = $this->organizationId();
        $search  = addcslashes($filters['q'] ?? '', '%_\\');
        $shares  = fn () => EquipmentShare::where('is_open', true)->with(['equipment.academicMajor', 'organization:id,name']);

        return view('backend.equipment-shares.index', [
            'tabs'          => $tabs,
            'tab'           => $tab,
            'own'           => $own,
            'q'             => $filters['q'] ?? '',
            'manages'       => $manages,
            'chosen'        => $manages && $tab === 'catalog' && ($filters['share'] ?? null) ? $shares()->when($own, fn ($q) => $q->where('organization_id', '!=', $own))->findOrFail($filters['share']) : null,
            'organizations' => $own === null ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'rows'          => match ($tab) {
                'catalog'  => $shares()->when($search !== '', fn ($q) => $q->whereHas('equipment', fn ($e) => $e->where('name', 'like', "%{$search}%")))->latest()->orderBy('id')->paginate(50)->withQueryString(),
                'mine'     => $this->equipment()->with(['share', 'organization:id,name', 'period:id,code'])->orderByDesc('created_at')->orderBy('id')->paginate(50)->withQueryString(),
                'bookings' => $this->visible()->with(['organization:id,name', 'provider:id,name', 'share.equipment'])->latest()->orderBy('id')->paginate(50)->withQueryString()
                    ->through(fn (EquipmentBooking $booking) => ['booking' => $booking, 'may' => $this->actions($booking, P::EQUIPMENT_SHARE_MANAGE->value, P::EQUIPMENT_SHARE_MANAGE->value)]),
            },
        ]);
    }

    public function share(Request $request, string $equipment): RedirectResponse
    {
        $found = $this->equipment()->findOrFail($equipment);
        $data  = $request->validate(['shared_quantity' => ['required', 'integer', 'min:1', 'max:999999'], 'terms' => ['nullable', 'string', 'max:500'], 'is_open' => ['required', 'boolean']],
            ['shared_quantity.*' => 'Số cho mượn phải là số nguyên từ 1 trở lên.', 'terms.max' => 'Điều kiện tối đa 500 ký tự.']);

        return $this->attempt(fn () => $this->writer->share($found, (int) $data['shared_quantity'], $data['terms'] ?? null, (bool) $data['is_open'], $request->user()), 'Đã lưu.');
    }

    public function book(Request $request, string $share): RedirectResponse
    {
        $own  = $this->organizationId();
        $data = $request->validate([
            'organization_id' => [Rule::requiredIf($own === null), 'nullable', 'uuid', 'exists:organizations,id'],
            'quantity'        => ['required', 'integer', 'min:1', 'max:999999'],
            'starts_on'       => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on'         => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'purpose'         => ['required', 'string', 'max:500'],
        ], ['organization_id.*' => 'Chọn cơ sở mượn.', 'quantity.*' => 'Số lượng phải là số nguyên từ 1 trở lên.', 'starts_on.*' => 'Ngày mượn phải từ hôm nay trở đi.',
            'ends_on.*' => 'Ngày trả không được trước ngày mượn.', 'purpose.*' => 'Nêu mục đích sử dụng, tối đa 500 ký tự.']);

        return $this->attempt(fn () => $this->writer->book(EquipmentShare::findOrFail($share), $own ?? $data['organization_id'], (int) $data['quantity'], $data['starts_on'], $data['ends_on'], $data['purpose'], $request->user()),
            'Đã gửi đơn mượn.', route('backend.equipment-shares.index', ['tab' => 'bookings']));
    }

    public function accept(Request $request, string $booking): RedirectResponse
    {
        $found = $this->received($booking);
        $note  = $this->note();

        return $this->attempt(fn () => $this->writer->accept($found, $note, $request->user()), 'Đã nhận cho mượn.');
    }

    public function reject(Request $request, string $booking): RedirectResponse
    {
        $found = $this->received($booking);
        $note  = $this->note(true);

        return $this->attempt(fn () => $this->writer->reject($found, $note, $request->user()), 'Đã từ chối đơn mượn.');
    }

    public function cancel(Request $request, string $booking): RedirectResponse
    {
        $found = $this->visible()->findOrFail($booking);
        abort_unless($this->actions($found, P::EQUIPMENT_SHARE_MANAGE->value, P::EQUIPMENT_SHARE_MANAGE->value)['cancel'], 403);
        $note = $this->note();

        return $this->attempt(fn () => $this->writer->cancel($found, $note, $request->user()), 'Đã hủy đơn mượn.');
    }

    /** Thiết bị đã được Sở xác nhận của tổ chức mình, và thiết bị đang chia sẻ dù đã bị mở lại. */
    private function equipment(): Builder
    {
        return TrainingEquipment::withoutTenant()->when($this->organizationId(), fn ($q, $id) => $q->where('organization_id', $id))
            ->where(fn ($q) => $q->where('status', TrainingDataStatus::Confirmed)->orWhereHas('share'));
    }

    private function visible(): Builder
    {
        return EquipmentBooking::involving(request()->user()->can(P::TRAINING_DATA_VIEW->value) ? null : $this->organizationId());
    }

    private function received(string $id): EquipmentBooking
    {
        return EquipmentBooking::query()->when($this->organizationId(), fn ($q, $own) => $q->where('provider_id', $own))->findOrFail($id);
    }
}
