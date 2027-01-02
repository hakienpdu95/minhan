{{-- series: cột => [tên, màu]. Riêng cột "wants" đếm người nên null là bị ẩn; các cột khác null là chưa có số liệu. --}}
@php
    // Dòng chưa phân loại không vẽ cột và không tính vào thang đo, vì thường lớn hơn hẳn và làm các nhóm khác khó so.
    $max  = max(1, ...array_map(fn ($row) => max(array_map(fn ($key) => $row[$key] ?? 0, array_keys($series))), array_filter($rows, fn ($row) => $row['key'] !== '?') ?: [[]]));
    $text = fn (string $key, ?int $n) => $n === null ? ($key === 'wants' ? 'đã ẩn' : 'chưa có số liệu') : number_format($n, 0, ',', '.');
@endphp
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4">
        <h2 class="font-semibold">{{ $title }}</h2>
        <p class="text-xs text-base-content/70">{{ $note }}</p>
    </div>
    <table class="table table-sm">
        <thead>
            <tr>
                <th>{{ $column }}</th>
                @foreach ($series as [$label, $color])<th class="text-right whitespace-nowrap"><span class="sd-key" style="background:var(--sd-{{ $color }})"></span>{{ $label }}</th>@endforeach
                <th class="w-1/4"><span class="sr-only">Biểu đồ so sánh</span></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
            @php($name = $row['key'] === '?' ? $unknown : $row['name'])
            <tr>
                <td class="min-w-48">{{ $name }}</td>
                @foreach ($series as $key => $_)
                <td class="text-right tabular-nums">@if ($row[$key] === null && $key !== 'wants')<span class="text-base-content/70" title="Chưa có số liệu">–</span>@else @include('backend.supply-demand._number', ['n' => $row[$key]]) @endif</td>
                @endforeach
                <td title="{{ $name }}: {{ collect($series)->map(fn ($s, $key) => mb_strtolower($s[0]) . ' ' . $text($key, $row[$key]))->join(', ') }}">
                    @foreach ($row['key'] === '?' ? [] : $series as $key => [$label, $color])<div class="sd-bar" style="width:{{ round(($row[$key] ?? 0) / $max * 100, 1) }}%;background:var(--sd-{{ $color }})"></div>@endforeach
                </td>
            </tr>
            @empty
            <tr><td colspan="{{ count($series) + 2 }}" class="text-center text-base-content/70 py-8">Chưa có số liệu.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
