<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Báo cáo {{ $period->name }}</title>
<style>
    body { font: 11px/1.45 "Noto Sans", "DejaVu Sans", Arial, sans-serif; color: #111; margin: 0; }
    h1 { font-size: 18px; margin: 0 0 6px; }
    h2 { font-size: 13px; margin: 18px 0 2px; break-after: avoid; }
    p, ul { margin: 0 0 6px; color: #444; }
    ul { padding-left: 16px; }
    .trial { border: 1px solid #b45309; color: #7c2d12; padding: 6px 8px; font-weight: 600; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #bbb; padding: 3px 6px; text-align: left; vertical-align: top; }
    th { background: #eee; }
    tr { break-inside: avoid; }
    .n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    th.n { white-space: normal; }
</style>
</head>
<body>
<h1>Báo cáo {{ $period->name }} ({{ $period->code }})</h1>
<p>Từ {{ $period->starts_on->format('d/m/Y') }} đến {{ $period->ends_on->format('d/m/Y') }}. Xuất lúc {{ now(\App\Services\PeriodReport::TIMEZONE)->format('d/m/Y H:i') }}.</p>
<div class="trial">{{ $notes[0] }}</div>
<ul>@foreach (array_slice($notes, 1) as $note)<li>{{ $note }}</li>@endforeach</ul>
@foreach ($sections as $section)
{{-- Cột chữ căn trái, cột có số căn phải. --}}
@php($numeric = array_map(fn ($i) => $section['rows'] !== [] && ! array_filter($section['rows'], fn ($row) => is_string($row[$i]) && ! in_array($row[$i], [\App\Services\PeriodReport::HIDDEN, \App\Services\PeriodReport::NONE], true)), array_keys($section['columns'])))
<h2>{{ $section['title'] }}</h2>
<p>{{ $section['note'] }}</p>
<table>
    <thead><tr>@foreach ($section['columns'] as $i => $column)<th @class(['n' => $numeric[$i]])>{{ $column }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($section['rows'] as $row)
        <tr>@foreach ($row as $i => $value)<td @class(['n' => $numeric[$i]])>{{ is_string($value) ? $value : number_format($value, is_float($value) ? 1 : 0, ',', '.') }}</td>@endforeach</tr>
        @empty
        <tr><td colspan="{{ count($section['columns']) }}">Chưa có số liệu.</td></tr>
        @endforelse
    </tbody>
</table>
@endforeach
</body>
</html>
