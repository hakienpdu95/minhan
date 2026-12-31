{{-- Ai chấm bao nhiêu, dựa vào đâu, tính vào kết quả bao nhiêu. Người quyết định kết quả đứng trước. --}}
@php
    $official = $snapshot->inputs->filter(fn ($i) => (float) $i->contribution_weight > 0);
    $self     = $snapshot->inputs->first(fn ($i) => (float) $i->contribution_weight <= 0 && $i->criterionResult?->numeric_score !== null);
    $distance = $self && $snapshot->numeric_score !== null ? $self->criterionResult->numeric_score - (float) $snapshot->numeric_score : 0;
@endphp
<ul class="divide-y divide-base-200 text-sm">
    @foreach ($snapshot->inputs->sortByDesc(fn ($i) => (float) $i->contribution_weight) as $input)
    @php
        $result     = $input->criterionResult;
        $assignment = $result?->form?->assignment;
        $weight     = (float) $input->contribution_weight;
    @endphp
    <li class="py-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p><strong>{{ $assignment?->assessor?->full_name ?? 'Không rõ' }}</strong> <span class="text-base-content/70">({{ Str::lcfirst($assignment?->assessment_method?->label() ?? 'không rõ nguồn') }})</span></p>
            <p><strong>{{ $result === null ? 'Không rõ' : ($result->is_insufficient_data ? 'Chưa đủ dữ liệu' : $result->numeric_score . '/5') }}</strong>, {{ $weight > 0 ? ($official->count() > 1 ? 'chiếm ' . number_format($weight * 100, 0) . '% kết quả' : 'quyết định kết quả') : 'chỉ để tham khảo' }}</p>
        </div>
        @foreach ($result?->resultEvidences ?? [] as $used)
        @if ($evidence = $used->mapping?->evidence)
        <div class="mt-1">Minh chứng: @can('view', $evidence)<a href="{{ route('backend.evidences.show', $evidence) }}" class="link">{{ $evidence->title }}</a>@else{{ $evidence->title }}@endcan
            @if (! $evidence->isUsableForScoring()) <span class="badge badge-sm badge-error">{{ $evidence->verification?->verification_status->label() ?? 'Chưa xác minh' }}</span>@endif
        </div>
        @elseif ($used->justification_reason)
        <p class="mt-1 text-base-content/80">Không kèm minh chứng. Lý do người chấm ghi: {{ $used->justification_reason }}</p>
        @endif
        @endforeach
    </li>
    @endforeach
</ul>
@if (abs($distance) >= 1)
<p class="text-sm rounded-lg bg-base-200 p-3">Tự đánh giá {{ $distance > 0 ? 'cao hơn' : 'thấp hơn' }} kết quả {{ number_format(abs($distance), fmod(abs($distance), 1) == 0 ? 0 : 1, ',', '.') }} điểm. Nên trao đổi để hai bên hiểu tiêu chí giống nhau.</p>
@endif
