{{-- Các phiếu của một người trong đợt và việc làm được với từng phiếu. Cần $cycle, $person (CyclePeople). $inline: điểm đã hiện ngay trang này nên chốt tại chỗ. --}}
<ul class="space-y-1.5">
    @foreach ($person->tasks as $task)
    @php
        $state = $task->form?->status;
        $who   = $task->assessment_method->label() . ($task->isSelfAssessment() ? '' : ': ' . $task->assessor->full_name);
    @endphp
    <li class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @if ($state === \Modules\Appraisal\Enums\AppraisalFormStatus::Submitted)
        @if ($inline ?? false)
        <a href="{{ route('backend.appraisal-forms.show', $task->form) }}" class="link link-hover">{{ $who }}</a>
        <span class="badge badge-sm badge-warning">Chờ chốt</span>
        @can('manage', $task->form)<form method="POST" action="{{ route('backend.appraisal-forms.complete', $task->form) }}">@csrf<button class="btn btn-primary btn-xs">Chốt phiếu</button></form>@endcan
        @else
        <span>{{ $who }}</span><a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $person->id]) }}" class="btn btn-primary btn-xs">Xem và chốt</a>
        @endif
        @else
        @if ($task->form)<a href="{{ route('backend.appraisal-forms.show', $task->form) }}" class="link link-hover">{{ $who }}</a>@else<span>{{ $who }}</span>@endif
        <span class="badge badge-sm {{ $task->isOverdue() ? 'badge-error' : ($state === \Modules\Appraisal\Enums\AppraisalFormStatus::Completed ? 'badge-success' : 'badge-ghost') }}">{{ $task->isOverdue() ? 'Quá hạn' : ($task->isOpen() ? 'Chưa nộp' : $state->label()) }}</span>
        @if ($task->isOpen() && $task->due_date)<span class="text-xs text-base-content/70">hạn {{ $task->due_date->format('d/m/Y') }}</span>@endif
        @endif
        @if ($state !== \Modules\Appraisal\Enums\AppraisalFormStatus::Completed && $cycle->training_order_id === null)
        <form method="POST" action="{{ route('backend.appraisal-cycles.assignments.destroy', [$cycle, $task]) }}" onsubmit="return confirm('Gỡ phiếu này khỏi đợt? Điểm đã chấm trong phiếu sẽ không dùng nữa.')">@csrf @method('DELETE')<button class="link text-xs text-error" aria-label="Gỡ phiếu {{ $task->assessment_method->label() }} của {{ $person->name ?? 'học viên' }}">Gỡ</button></form>
        @endif
    </li>
    @endforeach
</ul>
