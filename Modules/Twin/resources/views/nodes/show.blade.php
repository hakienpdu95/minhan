@extends('layouts.backend')
@section('title', 'Bản sao số – ' . $node->person->full_name)
@section('crumb', $node->person->full_name . ' – ' . $node->competency->name)

@section('content')
@php
    use Modules\GapAnalysis\Enums\GapCategory;
    use Modules\Twin\Support\TwinOverview;

    $current  = $node->currentSnapshot;
    $level    = $current?->levelValue();
    $target   = $item?->target;
    $position = $person?->position;
    $you      = $isSubject ? 'bạn' : 'người này';

    $headline = match (true) {
        $current === null                       => 'Chưa có kết quả.',
        $item?->category === GapCategory::Expired => "Kết quả đang ghi là {$current->levelLabel()}, nhưng minh chứng dùng để chấm không còn hiệu lực.",
        $level === null                         => 'Chưa đủ dữ liệu để xếp cấp.',
        $target === null                        => ($level === 0 ? 'Chưa đạt L1.' : "Đang ở cấp {$current->levelLabel()}.") . ($item ? ' Vị trí hiện tại không bắt buộc năng lực này.' : ''),
        $level >= $target                       => "Đang ở cấp {$current->levelLabel()}, đáp ứng mức L{$target} vị trí cần.",
        default                                 => ($level === 0 ? 'Chưa đạt L1' : "Đang ở cấp {$current->levelLabel()}") . ", vị trí cần L{$target}: còn thiếu " . ($target - $level) . ' cấp.',
    };
    $next = match (true) {
        $current === null                         => 'Cần ít nhất một phiếu đánh giá của quản lý hoặc chuyên gia được chốt.',
        $item?->category === GapCategory::Expired => 'Cần nộp minh chứng thay thế và chấm lại trong một đợt đánh giá mới.',
        $level === null                           => 'Cần bổ sung minh chứng, rồi chấm lại trong đợt đánh giá tiếp theo.',
        $target !== null && $level < $target      => 'Xem tiêu chí của các cấp còn thiếu ở thang bên dưới, bồi dưỡng và nộp minh chứng cho những tiêu chí đó.',
        ($current->confidence_level ?? 3) < 3     => 'Kết quả chưa thật chắc. Nên bổ sung minh chứng đã xác minh trước lần đánh giá sau.',
        default                                   => null,
    };
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $node->person->full_name }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $position ?? 'Chưa có hồ sơ vị trí' }} · {{ $node->organization->name }}@if ($person?->required) · Đạt {{ $person->met }}/{{ $person->required }} năng lực vị trí yêu cầu @endif</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($report)<a href="{{ route('backend.gap-analyses.show', $report) }}" class="btn btn-outline btn-sm">Báo cáo khoảng cách</a>@endif
        <a href="{{ $isSubject ? route('backend.twin.my') : route('backend.twin.nodes.index') }}" class="btn btn-ghost btn-sm">Về danh sách</a>
    </div>
</div>

@if (! $item)
<div class="alert py-2 px-4 mb-4 text-sm">Đây là kết quả của dòng hồ sơ đã gộp, giữ lại để tra cứu, không phải kết quả chính thức.</div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
    @if ($person)
    <nav class="card bg-base-100 border border-base-200 p-2" aria-label="Các năng lực của {{ $you }}">
        <h2 class="font-semibold px-3 py-2">Các năng lực của {{ $you }}</h2>
        <ul>
            @foreach ($person->items as $row)
            @php $selected = $row->nodeId === $node->id; @endphp
            <li>
                @if ($row->nodeId)<a href="{{ route('backend.twin.nodes.show', $row->nodeId) }}" @if ($selected) aria-current="page" @endif class="block rounded-lg px-3 py-2 hover:bg-base-200 {{ $selected ? 'bg-base-200' : '' }}">@else<div class="px-3 py-2">@endif
                    <span class="block text-sm {{ $selected ? 'font-semibold' : '' }}">{{ $row->name }}</span>
                    <span class="flex flex-wrap items-center justify-between gap-2 mt-0.5 text-xs text-base-content/70">
                        <span>{{ $row->nodeId ? $row->label : 'Chưa có' }}{{ $row->target ? ", cần L{$row->target}" : '' }}</span>
                        @include('twin::nodes._verdict', ['item' => $row])
                    </span>
                @if ($row->nodeId)</a>@else</div>@endif
            </li>
            @endforeach
        </ul>
    </nav>
    @endif

    <div class="space-y-4 {{ $person ? 'lg:col-span-2' : 'lg:col-span-3' }}">
        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="competency">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="competency" class="text-lg font-semibold">{{ $node->competency->name }}</h2>
                @if ($item)@include('twin::nodes._verdict')@endif
            </div>
            @if ($definition = $levels->first()?->competencyVersion?->definition)<p class="text-sm text-base-content/70 mt-1">{{ $definition }}</p>@endif

            <p class="text-base font-medium mt-4">{{ $headline }}</p>
            @if ($next)
            <p class="text-sm mt-1"><strong class="font-medium">Việc tiếp theo:</strong> {{ $next }}
                @if ($isSubject)@can('create', \Modules\Evidence\Models\Evidence::class)<a href="{{ route('backend.evidences.create') }}" class="link">Nộp minh chứng</a>@endcan @endif</p>
            @endif
            @if ($current)
            <p class="text-sm text-base-content/70 mt-1">Điểm {{ $current->numeric_score ?? 'chưa có' }}{{ $current->numeric_score !== null ? '/5' : '' }} · Độ tin cậy: {{ Str::lower(TwinOverview::confidenceLabel($current->confidence_level)) }} · Có kết quả ngày {{ $current->created_at->format('d/m/Y') }}</p>
            @endif

            @if ($levels->isNotEmpty())
            <h3 class="font-medium mt-5 mb-2">Thang cấp độ</h3>
            <ol class="space-y-1">
                @foreach ($levels as $step)
                @php $isNow = $level === $step->level_value; @endphp
                @php $isLacking = $level !== null && $target !== null && $step->level_value > $level && $step->level_value <= $target; @endphp
                <li class="rounded-lg border px-3 py-2 text-sm {{ $isNow ? 'border-primary bg-primary/5' : ($isLacking ? 'border-warning' : 'border-base-200') }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <strong>{{ $step->level_code }}</strong><span>{{ $step->general_behavior }}</span>
                        @if ($isNow)<span class="badge badge-sm badge-primary">{{ $item?->category === GapCategory::Expired ? 'Đang ghi, cần chấm lại' : 'Hiện có' }}</span>@endif
                        @if ($target === $step->level_value)<span class="badge badge-sm badge-outline">Vị trí cần</span>@endif
                    </div>
                    @if ($step->criteria->isNotEmpty())
                    <details @if ($isLacking) open @endif class="mt-1">
                        <summary class="cursor-pointer text-xs text-base-content/70 w-fit">{{ $isLacking ? 'Tiêu chí cần đạt' : 'Tiêu chí' }} ({{ $step->criteria->count() }})</summary>
                        <ul class="list-disc pl-5 mt-1 space-y-0.5">@foreach ($step->criteria as $criterion)<li>{{ $criterion->description }}</li>@endforeach</ul>
                    </details>
                    @endif
                </li>
                @endforeach
            </ol>
            @endif
        </section>

        @if ($current)
        <section class="card bg-base-100 border border-base-200" aria-labelledby="basis">
            <div class="p-5 pb-2">
                <h2 id="basis" class="font-semibold">Căn cứ của kết quả hiện nay</h2>
                <p class="text-sm text-base-content/70">Ai chấm, chấm bao nhiêu, dựa trên minh chứng nào.</p>
            </div>
            @include('twin::nodes._basis', ['snapshot' => $snapshots->firstWhere('id', $current->id) ?? $current])
        </section>
        @endif

        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="history">
            <h2 id="history" class="font-semibold">Các lần thay đổi</h2>
            <p class="text-sm text-base-content/70 mb-3">Mỗi lần có kết quả mới, hệ thống ghi thêm một bản và giữ nguyên bản cũ.</p>
            <ol class="space-y-2">
                @forelse ($snapshots as $snapshot)
                @php
                    $event  = $snapshot->triggerEvent;
                    $form   = $event?->sourceAppraisalForm();
                    $reason = match (true) {
                        $form !== null && $event->event_type === \Modules\Twin\Actions\ProcessFormVoidedAction::EVENT => "Hủy phiếu của {$form->assignment->assessor->full_name}",
                        $form !== null => "Chốt phiếu của {$form->assignment->assessor->full_name} (" . Str::lcfirst($form->assignment->assessment_method->label()) . ')',
                        ($evidence = $event?->sourceEvidence()) !== null => "Minh chứng \"{$evidence->title}\" " . ($evidence->verification?->verification_status?->value === 'expired' ? 'hết hiệu lực' : 'bị thu hồi') . ', cần chấm lại',
                        ($mapping = $event?->sourceMapping()) !== null => "Minh chứng \"{$mapping->evidence?->title}\" không còn được chấp nhận cho tiêu chí đã chấm, cần chấm lại",
                        default => 'Không rõ lý do',
                    };
                @endphp
                <li class="border border-base-200 rounded-lg px-3 py-2 text-sm">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="text-base-content/70 whitespace-nowrap">{{ $snapshot->created_at->format('d/m/Y H:i') }}</span>
                        <strong class="font-medium">{{ $snapshot->levelLabel() }}</strong>
                        <span class="grow">{{ $reason }}</span>
                        @if ($snapshot->id === $node->current_snapshot_id)<span class="badge badge-sm badge-primary">Hiện nay</span>@endif
                    </div>
                    <details class="mt-1">
                        <summary class="cursor-pointer text-xs text-base-content/70 w-fit">Chi tiết bản T{{ $snapshot->version_number - 1 }}</summary>
                        @if ($snapshot->id !== $node->current_snapshot_id)@include('twin::nodes._basis')@endif
                        <p class="text-xs text-base-content/70 mt-2">Điểm {{ $snapshot->numeric_score ?? 'chưa có' }} · Quy tắc chấm {{ $snapshot->scoringRuleVersion->version_number ?? 'không rõ' }} · Mã chống sửa <code>{{ substr($snapshot->snapshot_hash, 0, 16) }}…</code>
                            @if ($canVerifyHash)
                            <button type="button" class="btn btn-ghost btn-xs verify-hash" data-url="{{ route('backend.twin.nodes.verify-hash', [$node, $snapshot]) }}">Kiểm tra bản ghi có bị sửa không</button>
                            <span role="status"></span>
                            @endif
                        </p>
                    </details>
                </li>
                @empty
                <li class="text-sm text-base-content/70">Chưa có.</li>
                @endforelse
            </ol>
        </section>
    </div>
</div>

@if ($canVerifyHash)
<script>
document.querySelectorAll('.verify-hash').forEach((button) => button.addEventListener('click', async () => {
    const status = button.nextElementSibling;
    status.textContent = 'Đang kiểm tra…';
    try {
        const response = await fetch(button.dataset.url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' } });
        if (! response.ok) throw new Error(response.status);
        status.textContent = (await response.json()).valid ? 'Khớp, chưa bị sửa.' : 'Không khớp: dữ liệu có thể đã bị sửa.';
    } catch { status.textContent = 'Không kiểm tra được, hãy thử lại.'; }
}));
</script>
@endif
@endsection
