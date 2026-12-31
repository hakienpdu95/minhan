@props(['text'])
{{-- Tiêu chí của khung lõi viết "Mô tả. Chỉ báo: (1) …; (2) …": tách thành câu chính và danh sách để dễ đọc. Dạng khác thì in nguyên. --}}
@php
    $hasSigns = preg_match('/^(.*?)\s*Chỉ báo:\s*(\(1\).+)$/us', $text, $match) === 1;
    $signs    = $hasSigns ? preg_split('/[;.]?\s*\(\d+\)\s*/u', $match[2], -1, PREG_SPLIT_NO_EMPTY) : [];
@endphp
<div {{ $attributes }}>
    <p>{{ $hasSigns ? $match[1] : $text }}</p>
    @if ($signs)
    <ul class="list-disc pl-5 mt-1 space-y-0.5 text-base-content/80">@foreach ($signs as $sign)<li>{{ rtrim(trim($sign), ';.') }}</li>@endforeach</ul>
    @endif
</div>
