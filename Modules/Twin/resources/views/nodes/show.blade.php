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

    // Kết quả chỉ dựa vào nhận định của người chấm thì phải nói rõ.
    $weighted   = $current ? $snapshots->firstWhere('id', $current->id)?->inputs->filter(fn ($i) => (float) $i->contribution_weight > 0) : null;
    $noEvidence = $weighted?->isNotEmpty() && $weighted->every(fn ($i) => ($i->criterionResult?->resultEvidences ?? collect())->every(fn ($used) => $used->mapping_id === null));
    $lacking    = $level !== null && $target !== null ? $levels->filter(fn ($step) => $step->level_value > $level && $step->level_value <= $target) : collect();
    $groups     = $person ? [
        'Còn thiếu'                => $person->gaps,
        'Chưa kết luận được'       => $person->unclear,
        'Đã đáp ứng'               => $person->items->where('category', GapCategory::Met),
        'Vị trí không bắt buộc'    => $person->items->filter(fn ($i) => $i->category === null && $i->nodeId !== null),
    ] : [];

    $headline = match (true) {
        $current === null                       => 'Chưa có kết quả.',
        $item?->category === GapCategory::Expired => "Kết quả đang ghi là {$current->levelLabel()}, nhưng minh chứng dùng để chấm không còn hiệu lực.",
        $level === null                         => 'Chưa đủ dữ liệu để xếp cấp.',
        $target === null                        => ($level === 0 ? 'Chưa đạt L1.' : "Đang ở cấp {$current->levelLabel()}.") . ($item ? ' Vị trí hiện tại không bắt buộc năng lực này.' : ''),
        $level >= $target                       => "Đang ở cấp {$current->levelLabel()}, đáp ứng mức L{$target} vị trí cần.",
        default                                 => ($level === 0 ? 'Chưa đạt L1' : "Đang ở cấp {$current->levelLabel()}") . ", vị trí cần L{$target}: còn thiếu " . ($target - $level) . ' cấp.',
    };
    $having   = $level ? $levels->firstWhere('level_value', $level) : null;
    $expired  = $item?->category === GapCategory::Expired;
    $aim      = $lacking->first()?->criteria->first(); // tiêu chí của cấp kế tiếp
    $advice   = $aim ? ($suggestions[$aim->id] ?? []) : [];
    $submit   = $maySubmit ? route('backend.evidences.create', array_filter(['person_id' => $isSubject ? null : $node->person->canonical()->id, 'criterion_id' => $aim?->id])) : null;
    $cycles   = auth()->user()->can('create', \Modules\Appraisal\Models\AppraisalCycle::class) ? route('backend.appraisal-cycles.index') : null;
    $training = ! $isSubject && auth()->user()->can('gap_dev.manage') ? route('backend.gap-summaries.index') : null;
    $rescore  = ['Chấm lại trong đợt đánh giá tới', 'Quản lý hoặc chuyên gia chấm; chốt phiếu xong thì kết quả ở trang này tự cập nhật.', $cycles, 'Mở đợt đánh giá'];
    // Mỗi bước: việc cần làm, giải thích, liên kết, chữ trên nút.
    $todo = match (true) {
        $item === null || ($target === null && ! $expired && $current !== null) => [],
        $expired => [['Nộp minh chứng thay thế', 'Bản cũ đã hết hạn, bị thu hồi hoặc bị bác bỏ. Xem bản nào ở phần "Vì sao có kết quả này".', $submit, 'Nộp minh chứng'], $rescore],
        $current === null || $level === null => [['Bổ sung minh chứng', 'Người chấm chưa đủ căn cứ để xếp cấp.', $submit, 'Nộp minh chứng'], $rescore],
        $lacking->isNotEmpty() => [
            ['Rèn luyện để làm được các việc của ' . $lacking->first()->level_code, $training ? 'Nhiều người cùng thiếu thì gộp lại để đặt lớp bồi dưỡng.' : 'Xem cột "Cần làm được" ở trên.', $training, 'Tổng hợp để đặt lớp'],
            ['Nộp minh chứng đã làm được', $advice ? "Ví dụ: {$advice[0]}." : 'Tài liệu, sản phẩm hoặc ghi nhận công việc cho thấy đã làm được các việc trên.', $submit, 'Nộp minh chứng'],
            $rescore,
        ],
        $noEvidence => [['Nộp minh chứng cho cấp đang có', 'Kết quả đã đạt nhưng mới dựa vào nhận định của người chấm; có minh chứng thì lần sau chắc hơn.', $submit, 'Nộp minh chứng']],
        default => [],
    };
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $node->person->full_name }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $position ?? 'Chưa có hồ sơ vị trí' }} · {{ $node->organization->name }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if ($colleagues->count() > 1)
        <div class="w-72">
            <select class="select select-bordered select-sm w-full ts-init" aria-label="Xem người khác trong đơn vị" onchange="if (this.value) location.href = this.value">
                <option value="">Xem người khác trong đơn vị</option>
                @foreach ($colleagues as $other)
                @if ($other->id !== $person?->id)<option value="{{ route('backend.twin.nodes.show', $other->firstNodeId) }}">{{ $other->name }}{{ $other->required ? " (đạt {$other->met}/{$other->required})" : '' }}</option>@endif
                @endforeach
            </select>
        </div>
        @endif
        <a href="{{ $isSubject ? route('backend.twin.my') : route('backend.twin.nodes.index') }}" class="btn btn-ghost btn-sm">Về danh sách</a>
    </div>
</div>

@if ($person?->required)
<section class="card bg-base-100 border border-base-200 p-5 mb-4" aria-label="Tổng quan">
    <p class="text-lg font-semibold">Đạt {{ $person->met }}/{{ $person->required }} năng lực vị trí yêu cầu{{ $person->gaps->isNotEmpty() ? ", còn thiếu {$person->gaps->count()}" : '' }}{{ $person->unclear->isNotEmpty() ? ", chưa kết luận được {$person->unclear->count()}" : '' }}.</p>
    <div class="flex h-2 rounded-full overflow-hidden bg-base-200 mt-3" aria-hidden="true">
        <div class="bg-success" style="width: {{ $person->met / $person->required * 100 }}%"></div>
        <div class="bg-warning" style="width: {{ $person->gaps->count() / $person->required * 100 }}%"></div>
    </div>
    <p class="flex flex-wrap gap-x-5 gap-y-1 mt-2 text-sm text-base-content/70">
        <span><span class="inline-block size-2.5 rounded-sm bg-success"></span> Đạt</span><span><span class="inline-block size-2.5 rounded-sm bg-warning"></span> Còn thiếu</span>@if ($person->unclear->isNotEmpty())<span><span class="inline-block size-2.5 rounded-sm bg-base-300"></span> Chưa kết luận được</span>@endif
        <span>L1 là cấp thấp nhất, L5 là cao nhất.</span>
    </p>
</section>
@endif

@if (! $item)
<div class="alert py-2 px-4 mb-4 text-sm">Đây là kết quả của dòng hồ sơ đã gộp, giữ lại để tra cứu, không phải kết quả chính thức.</div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-start">
    @if ($person)
    <nav class="card bg-base-100 border border-base-200 p-2" aria-label="Các năng lực của {{ $you }}">
        <h2 class="font-semibold px-3 py-2">Các năng lực của {{ $you }}</h2>
        @foreach ($groups as $label => $rows)
        @continue($rows->isEmpty())
        <h3 class="px-3 pt-3 pb-1 text-xs font-semibold text-base-content/70">{{ $label }} ({{ $rows->count() }})</h3>
        <ul>
            @foreach ($rows as $row)
            @php $selected = $row->nodeId === $node->id; @endphp
            <li>
                @if ($row->nodeId)<a href="{{ route('backend.twin.nodes.show', $row->nodeId) }}" @if ($selected) aria-current="page" @endif class="block rounded-lg px-3 py-2 hover:bg-base-200 {{ $selected ? 'bg-base-200' : '' }}">@else<div class="px-3 py-2">@endif
                    <span class="block text-sm {{ $selected ? 'font-semibold' : '' }}">{{ $row->name }}</span>
                    @include('twin::nodes._ladder', ['level' => $row->level, 'target' => $row->target])
                    <span class="block mt-0.5 text-xs text-base-content/70">{{ $row->category === GapCategory::Expired ? 'Cần chấm lại' : ($row->nodeId ? $row->label : 'Chưa có kết quả') }}{{ $row->target ? ", vị trí cần L{$row->target}" : '' }}</span>
                @if ($row->nodeId)</a>@else</div>@endif
            </li>
            @endforeach
        </ul>
        @endforeach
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
            @if ($current)
            <p class="text-sm mt-1 text-base-content/80">Điểm {{ $current->numeric_score !== null ? number_format((float) $current->numeric_score, 1, ',', '.') . '/5' : 'chưa có' }}, độ tin cậy {{ Str::lower(TwinOverview::confidenceLabel($current->confidence_level)) }}, có từ ngày {{ $current->created_at->format('d/m/Y') }}.{{ $noEvidence ? ' Chưa có minh chứng nào kèm theo, kết quả chỉ dựa vào nhận định của người chấm.' : '' }}</p>
            @endif

            @if ($levels->isNotEmpty())
            <ol class="grid grid-cols-5 gap-1.5 mt-4 text-sm" aria-label="Thang cấp độ">
                @foreach ($levels as $step)
                @php
                    $isNow  = $step->level_value === $level;
                    $isGoal = $step->level_value === $target;
                    $tone   = $level !== null && $step->level_value <= $level ? 'border-primary' : ($lacking->contains($step) ? 'border-warning' : 'border-base-300');
                @endphp
                <li class="border-t-4 pt-2 {{ $tone }}">
                    <p class="font-semibold">{{ $step->level_code }}</p>
                    <p class="text-xs text-base-content/70">{{ Str::limit(Str::before($step->general_behavior, ':'), 40) }}</p>
                    @if ($isNow)<p class="text-xs font-semibold mt-1">{{ $expired ? 'Đang ghi' : 'Hiện có' }}</p>@endif
                    @if ($isGoal)<p class="text-xs font-semibold mt-1">Vị trí cần</p>@endif
                </li>
                @endforeach
            </ol>
            @endif

            @if ($having || $lacking->isNotEmpty())
            <div class="grid gap-4 mt-5 text-sm {{ $having && $lacking->isNotEmpty() ? 'md:grid-cols-2' : '' }}">
                @if ($having)
                <div class="rounded-lg border border-base-300 p-3">
                    <h3 class="font-semibold">{{ $expired ? 'Được ghi nhận ở' : 'Đang làm được ở' }} {{ $having->level_code }}</h3>
                    @foreach ($having->criteria as $criterion)<x-criterion-text :text="$criterion->description" class="mt-1" />@endforeach
                </div>
                @endif
                @if ($lacking->isNotEmpty())
                <div class="rounded-lg border border-warning p-3">
                    <h3 class="font-semibold">Cần làm được để đạt L{{ $target }}</h3>
                    @foreach ($lacking as $step)
                    @if ($lacking->count() > 1)<p class="font-semibold mt-2">{{ $step->level_code }}</p>@endif
                    @foreach ($step->criteria as $criterion)<x-criterion-text :text="$criterion->description" class="mt-1" />@endforeach
                    @endforeach
                </div>
                @endif
            </div>
            @endif

            @if ($todo)
            <h3 class="font-semibold mt-5">Việc tiếp theo</h3>
            <ol class="mt-1 divide-y divide-base-200 text-sm">
                @foreach ($todo as [$task, $why, $url, $button])
                <li class="py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-3">
                    <div><p class="font-semibold">{{ $loop->iteration }}. {{ $task }}</p><p class="text-base-content/80">{{ $why }}</p></div>
                    @if ($url)<a href="{{ $url }}" class="btn btn-outline btn-sm shrink-0">{{ $button }}</a>@endif
                </li>
                @endforeach
            </ol>
            @endif

            @if ($levels->isNotEmpty())
            <details class="mt-5 text-sm">
                <summary class="cursor-pointer w-fit link">Đọc tiêu chí của cả năm cấp</summary>
                <ol class="mt-2 divide-y divide-base-200">
                    @foreach ($levels as $step)
                    <li class="py-2">
                        <p class="flex flex-wrap items-center gap-2"><strong>{{ $step->level_code }}</strong> {{ $step->general_behavior }}
                            @if ($level === $step->level_value)<span class="badge badge-sm badge-primary">{{ $item?->category === GapCategory::Expired ? 'Đang ghi, cần chấm lại' : 'Hiện có' }}</span>@endif
                            @if ($target === $step->level_value)<span class="badge badge-sm badge-outline">Vị trí cần</span>@endif
                        </p>
                        @foreach ($step->criteria as $criterion)<x-criterion-text :text="$criterion->description" class="mt-1 text-base-content/80" />@endforeach
                    </li>
                    @endforeach
                </ol>
            </details>
            @endif
        </section>

        @if ($current)
        <section class="card bg-base-100 border border-base-200" aria-labelledby="basis">
            <div class="p-5 pb-0">
                <h2 id="basis" class="font-semibold">Vì sao có kết quả này</h2>
            </div>
            <div class="px-5 pb-4">@include('twin::nodes._basis', ['snapshot' => $snapshots->firstWhere('id', $current->id) ?? $current])</div>
        </section>
        @endif

        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="history">
            <h2 id="history" class="font-semibold">Lịch sử thay đổi</h2>
            <p class="text-sm text-base-content/70 mb-3">{{ $snapshots->count() > 1 ? 'Bản mới ở trên. Bản cũ được giữ nguyên, không sửa được.' : 'Mới có một lần chấm. Lần sau sẽ ghi thêm bản mới, bản này vẫn giữ nguyên.' }}</p>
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

@push('styles')
@vite(['Modules/Evidence/resources/assets/sass/evidence.scss'], 'build/backend')
@endpush
<x-form-widgets />
