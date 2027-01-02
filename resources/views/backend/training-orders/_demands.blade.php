{{-- Nhu cầu đã xác nhận: đặt được thì lên trước, chưa đặt được thì gấp lại kèm lý do. Tham số: period, demands, teachers, shortages, writer, number. --}}
@php
    $rows = $demands->map(function ($demand) use ($writer, $shortages, $teachers) {
        $code = substr($demand->jobCategory->code, 0, 4);
        [$own, $short, $schools] = [$writer->unordered($demand), $shortages[$code] ?? null, collect($teachers[$code] ?? [])->reject($demand->organization_id)->count()];

        return ['demand' => $demand, 'own' => $own, 'short' => $short, 'schools' => $schools, 'blocked' => match (true) {
            $own === 0     => 'Đã đặt đủ',
            $short === 0   => 'Không còn thiếu',
            $schools === 0 => 'Chưa có cơ sở dạy',
            default        => null,
        }];
    });
    [$ready, $blocked] = $rows->partition(fn ($row) => $row['blocked'] === null);
    $manyUnits = $demands->pluck('organization_id')->unique()->count() > 1;
@endphp
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4 pb-2">
        <h2 class="font-semibold">Nhu cầu có thể đặt hàng <span class="font-normal text-base-content/70">({{ $ready->count() }})</span></h2>
        @if ($ready->isNotEmpty() && \App\Support\OpenPeriodEstimate::applies($period))<p class="text-xs text-base-content/70">{{ \App\Support\Wording::scope() }} còn thiếu: {{ \App\Support\OpenPeriodEstimate::label() }}.</p>@endif
    </div>
    @if ($ready->isNotEmpty())
    @include('backend.training-orders._demand-rows', ['rows' => $ready])
    @else
    <p class="text-sm text-base-content/70 px-4 pb-4">{{ $rows->isEmpty() ? 'Chưa có nhu cầu tuyển dụng nào được xác nhận trong kỳ này.' : 'Chưa có nhu cầu nào đặt được lúc này.' }}</p>
    @endif
    @if ($blocked->isNotEmpty())
    <details class="border-t border-base-200"><summary class="cursor-pointer px-4 py-3 text-sm">Chưa đặt được ({{ $blocked->count() }}): {{ mb_strtolower($blocked->countBy('blocked')->map(fn ($n, $why) => "{$n} {$why}")->join(', ')) }}</summary>
        @include('backend.training-orders._demand-rows', ['rows' => $blocked])
    </details>
    @endif
</div>
