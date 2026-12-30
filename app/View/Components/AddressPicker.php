<?php

namespace App\View\Components;

use App\Models\Province;
use App\Models\Ward;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

/** Hai ô chọn tỉnh, thành phố và xã, phường đi cùng nhau. Xã của tỉnh đang chọn được dựng sẵn; đổi tỉnh thì tải xã của tỉnh mới. */
class AddressPicker extends Component
{
    public Collection $provinces;

    public Collection $wards;

    /** Chỉ được chọn trong $only: xã theo từng tỉnh, để trình duyệt không phải tải thêm xã ngoài phạm vi. */
    public ?array $choices = null;

    /** @param  list<string>|null  $only  mã các xã được chọn; null = mọi xã */
    public function __construct(
        public ?string $provinceValue = null,
        public ?string $wardValue     = null,
        public bool    $required      = false,
        public string  $instanceId    = 'addr',
        public string  $nameProvince  = 'province_code',
        public string  $nameWard      = 'ward_code',
        public string  $provinceLabel = 'Tỉnh, thành phố',
        public string  $wardLabel     = 'Phường, xã',
        public bool    $compact       = false,
        ?array         $only          = null,
    ) {
        $columns = ['ward_code', 'name', 'province_code'];
        $allowed = $only === null ? null : Ward::whereIn('ward_code', $only)->where('is_active', true)->orderBy('name')->get($columns);
        $this->provinces = Province::orderBy('name')->when($allowed, fn ($q) => $q->whereIn('province_code', $allowed->pluck('province_code')->unique()))
            ->get(['province_code', 'name', 'place_type']);
        $this->choices = $allowed?->groupBy('province_code')->map->map(fn (Ward $ward) => ['ward_code' => $ward->ward_code, 'name' => $ward->name])->all();

        // Giữ cả xã đang lưu, kể cả khi xã đó đã ngừng dùng.
        $this->wards = match (true) {
            $allowed !== null           => $allowed->where('province_code', $provinceValue)->values(),
            (string) $provinceValue !== '' => Ward::where('province_code', $provinceValue)
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('ward_code', $wardValue))->orderBy('name')->get($columns),
            default                     => new Collection,
        };
    }

    public function render(): \Illuminate\Contracts\View\View
    {
        return view('components.address-picker');
    }
}
