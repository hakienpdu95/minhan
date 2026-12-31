@props(['text'])
{{-- Tiêu chí: câu chính, rồi các biểu hiện nhìn thấy được. --}}
@php [$lead, $signs] = \Modules\CompetencyFramework\Models\Criterion::parts($text); @endphp
<div {{ $attributes }}>
    <p>{{ $lead }}</p>
    @if ($signs)
    <ul class="list-disc pl-5 mt-1 space-y-0.5 text-base-content/80">@foreach ($signs as $sign)<li>{{ $sign }}</li>@endforeach</ul>
    @endif
</div>
