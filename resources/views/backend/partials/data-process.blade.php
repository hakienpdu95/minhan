{{-- Kỳ đang làm và quy trình của kỳ đó. Chọn kỳ ở đây thì mọi trang trong quy trình theo kỳ này; bước mờ là bước người khác làm. --}}
@php
    $flow       = app(\App\Services\PeriodFlow::class);
    $flowPeriod = \App\Support\CurrentPeriod::get();
@endphp
<section aria-label="Quy trình thu thập số liệu" class="card bg-base-100 border border-base-200 mt-3 mb-5">
    @if ($flowPeriod)
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 pt-3 text-sm">
        <label for="flow-period" class="font-medium">Kỳ đang làm</label>
        <div class="w-full sm:w-80"><select id="flow-period" autocomplete="off" class="select select-bordered select-sm w-full ts-init" onchange="if (this.value) location.href = this.value">
            @foreach (\App\Support\CurrentPeriod::all()->groupBy(fn ($item) => $item->status === \App\Enums\ReportingPeriodStatus::Locked ? 'Đã chốt' : 'Đang mở')->sortKeys() as $group => $items)
            <optgroup label="{{ $group }}">
                @foreach ($items as $item)<option value="{{ $flow->switchTo($item) }}" @selected($item->is($flowPeriod))>{{ $item->name }} ({{ $item->code }})</option>@endforeach
            </optgroup>
            @endforeach
        </select></div>
        <span class="badge badge-sm {{ $flowPeriod->status->badgeClass() }}">{{ $flowPeriod->status->label() }}</span>
        @if ($flowPeriod->status !== \App\Enums\ReportingPeriodStatus::Draft)<span class="text-base-content/70">Chỉ xem, không sửa được số liệu</span>@endif
    </div>
    @endif
    <x-process-steps :steps="$flow->steps(auth()->user(), $flowPeriod)" />
</section>

{{-- Mọi trang trong quy trình đều có ô chọn tìm được và ô chọn ngày. --}}
@push('styles')
    @vite(['resources/scss/pages/reporting-periods.scss'], 'build/backend')
@endpush
@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/flatpickr.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush
