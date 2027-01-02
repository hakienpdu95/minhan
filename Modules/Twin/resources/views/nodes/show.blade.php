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
        $target === null                        => ($level === 0 ? 'Chưa đạt cấp nào.' : "Đang ở cấp {$current->levelLabel()}.") . ($item ? ' Vị trí hiện tại không bắt buộc năng lực này.' : ''),
        $level >= $target                       => "Đang ở cấp {$current->levelLabel()}, đáp ứng yêu cầu của vị trí (" . TwinOverview::levelLabel($target) . ').',
        default                                 => ($level === 0 ? 'Chưa đạt cấp nào' : "Đang ở cấp {$current->levelLabel()}") . ', vị trí cần ' . TwinOverview::levelLabel($target) . ': còn thiếu ' . ($target - $level) . ' cấp.',
    };
    $expired  = $item?->category === GapCategory::Expired;
    $aim      = $lacking->first()?->criteria->first(); // tiêu chí của cấp kế tiếp
    $advice   = $aim ? ($suggestions[$aim->id] ?? []) : [];
    $submit   = $maySubmit ? route('backend.evidences.create', array_filter(['person_id' => $isSubject ? null : $node->person->canonical()->id, 'criterion_id' => $aim?->id])) : null;
    $cycles   = auth()->user()->can('create', \Modules\Appraisal\Models\AppraisalCycle::class) ? route('backend.appraisal-cycles.index') : null;
    $training = ! $isSubject && auth()->user()->can('gap_dev.manage') ? route('backend.gap-summaries.index') : null;
    $rescore  = ['Chấm lại trong đợt đánh giá tới', null, $cycles, 'Mở đợt đánh giá'];
    // Mỗi bước: việc cần làm, giải thích, liên kết, chữ trên nút.
    $todo = match (true) {
        $item === null || ($target === null && ! $expired && $current !== null) => [],
        $expired => [['Nộp minh chứng thay thế', 'Bản cũ đã hết hạn, bị thu hồi hoặc bị bác bỏ.', $submit, 'Nộp minh chứng'], $rescore],
        $current === null || $level === null => [['Bổ sung minh chứng', 'Người chấm chưa đủ căn cứ để xếp cấp.', $submit, 'Nộp minh chứng'], $rescore],
        $lacking->isNotEmpty() => [
            ['Rèn luyện để làm được các việc của cấp ' . $lacking->first()->label(), $training ? 'Gộp với những người cùng thiếu để đặt lớp.' : null, $training, 'Tổng hợp để đặt lớp'],
            ['Nộp minh chứng đã làm được', $advice ? "Ví dụ: {$advice[0]}." : null, $submit, 'Nộp minh chứng'],
            $rescore,
        ],
        $noEvidence => [['Nộp minh chứng cho cấp đang có', 'Để lần chấm sau có căn cứ chắc hơn.', $submit, 'Nộp minh chứng']],
        default => [],
    };

    $shownLevel = $expired ? $level : ($lacking->first()?->level_value ?? ($level ?: $target)); // cấp mở sẵn: cấp phải đạt tiếp, không thiếu thì cấp đang có
    $shownLevel = $levels->contains('level_value', $shownLevel) ? $shownLevel : $levels->first()?->level_value;
    $latest     = $current ? ($snapshots->firstWhere('id', $current->id) ?? $current) : null;
    $earlier    = $snapshots->where('id', '!=', $current?->id);
    $reasonOf   = function ($snapshot): string {
        $event = $snapshot->triggerEvent;
        $form  = $event?->sourceAppraisalForm();

        return match (true) {
            $form !== null && $event->event_type === \Modules\Twin\Actions\ProcessFormVoidedAction::EVENT => "Hủy phiếu của {$form->assignment->assessor->full_name}",
            $form !== null => "Chốt phiếu của {$form->assignment->assessor->full_name}",
            ($evidence = $event?->sourceEvidence()) !== null => "Minh chứng \"{$evidence->title}\" " . ($evidence->verification?->verification_status?->value === 'expired' ? 'hết hiệu lực' : 'bị thu hồi') . ', cần chấm lại',
            ($mapping = $event?->sourceMapping()) !== null => "Minh chứng \"{$mapping->evidence?->title}\" không còn được chấp nhận cho tiêu chí đã chấm, cần chấm lại",
            default => 'Không rõ lý do',
        };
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
        @if ($isSubject)<a href="{{ route('backend.twin.my') }}" class="btn btn-ghost btn-sm">Về Bản sao số của tôi</a>@endif
    </div>
</div>

@if (! $item)
<div class="alert py-2 px-4 mb-4 text-sm">Đây là kết quả của dòng hồ sơ đã gộp, giữ lại để tra cứu, không phải kết quả chính thức.</div>
@endif

<div class="grid grid-cols-1 gap-4 items-start {{ $person ? 'lg:grid-cols-[19rem_minmax(0,1fr)]' : '' }}">
    @if ($person)
    <nav class="card bg-base-100 border border-base-200 p-2 min-w-0" aria-label="Các năng lực của {{ $you }}" x-data="{ open: false }">
        <div class="flex items-start justify-between gap-2 px-3 py-2">
            <h2 class="font-semibold">{{ $person->required ? "Đạt {$person->met}/{$person->required} năng lực vị trí cần" : 'Các năng lực' }}</h2>
            <button type="button" class="btn btn-xs btn-outline lg:hidden" :aria-expanded="open" aria-controls="competencies" @click="open = ! open" x-text="open ? 'Thu gọn' : 'Xem năng lực khác'">Xem năng lực khác</button>
        </div>
        <div id="competencies" class="hidden lg:block" :class="open && '!block'">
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
                    <span class="block mt-0.5 text-xs text-base-content/70">{{ $row->category === GapCategory::Expired ? 'Cần chấm lại' : ($row->nodeId ? $row->label : 'Chưa có kết quả') }}{{ $row->target ? ' · cần ' . TwinOverview::levelLabel($row->target) : '' }}</span>
                @if ($row->nodeId)</a>@else</div>@endif
            </li>
            @endforeach
        </ul>
        @endforeach
        </div>
    </nav>
    @endif

    <div class="space-y-4 min-w-0">
        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="competency">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="competency" class="text-lg font-semibold">{{ $node->competency->name }}</h2>
                @if ($item)@include('twin::nodes._verdict')@endif
            </div>
            <p class="font-medium mt-2">{{ $headline }}</p>
            @if ($current)
            <p class="text-sm mt-0.5 text-base-content/70">Điểm {{ $current->numeric_score !== null ? number_format((float) $current->numeric_score, 1, ',', '.') . '/5' : 'chưa có' }} · Độ tin cậy {{ Str::lower(TwinOverview::confidenceLabel($current->confidence_level)) }}{{ $noEvidence ? ' · Chưa có minh chứng kèm theo' : '' }}</p>
            @endif

            @if ($levels->isNotEmpty())
            {{-- Thang cấp cũng là nút chọn cấp để đọc tiêu chí. --}}
            <div x-data="{ shown: {{ $shownLevel }} }">
            <div class="grid grid-cols-5 gap-1.5 mt-4 text-sm" role="group" aria-label="Chọn cấp để xem tiêu chí">
                @foreach ($levels as $step)
                @php $tone = $level !== null && $step->level_value <= $level ? 'border-primary' : ($lacking->contains($step) ? 'border-warning' : 'border-base-300'); @endphp
                <button type="button" @click="shown = {{ $step->level_value }}" :aria-pressed="shown === {{ $step->level_value }}" aria-pressed="{{ $shownLevel === $step->level_value ? 'true' : 'false' }}"
                    class="flex flex-col items-start text-left min-w-0 border-t-4 p-2 cursor-pointer hover:bg-base-200 aria-pressed:bg-base-200 {{ $tone }}">
                    <span class="font-semibold max-sm:text-xs">{{ Str::before($step->label(), ' (') }}</span>
                    <span class="text-xs text-base-content/70">{{ $step->level_value }}/5</span>
                    @if ($step->level_value === $level)<span class="text-xs font-semibold mt-1">{{ $expired ? 'Đang ghi' : 'Hiện có' }}</span>@endif
                    @if ($step->level_value === $target)<span class="text-xs font-semibold mt-1">Vị trí cần</span>@endif
                </button>
                @endforeach
            </div>
            @foreach ($levels as $step)
            <div x-show="shown === {{ $step->level_value }}" @if ($shownLevel !== $step->level_value) style="display: none" @endif class="rounded-lg bg-base-200 p-4 mt-1.5 text-sm">
                <h3 class="font-semibold">{{ match (true) {
                    $step->level_value === $level => ($expired ? 'Được ghi nhận ở cấp ' : 'Đang làm được ở cấp ') . $step->label(),
                    $lacking->contains($step)     => "Cần làm được ở cấp {$step->label()}",
                    default                       => "Tiêu chí cấp {$step->label()}",
                } }}</h3>
                @foreach ($step->criteria as $criterion)<x-criterion-text :text="$criterion->description" class="mt-1" />@endforeach
            </div>
            @endforeach
            </div>
            @endif

            @if ($todo)
            <h3 class="font-semibold mt-5">Việc tiếp theo</h3>
            <ol class="mt-1 divide-y divide-base-200 text-sm">
                @foreach ($todo as [$task, $why, $url, $button])
                <li class="py-2.5 flex flex-wrap sm:flex-nowrap items-center justify-between gap-3">
                    <div><p class="font-semibold">{{ $loop->iteration }}. {{ $task }}</p>@if ($why)<p class="text-base-content/70">{{ $why }}</p>@endif</div>
                    @if ($url)<a href="{{ $url }}" class="btn btn-outline btn-sm shrink-0">{{ $button }}</a>@endif
                </li>
                @endforeach
            </ol>
            @endif

        </section>

        @if ($latest)
        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="basis">
            <h2 id="basis" class="font-semibold">Vì sao có kết quả này</h2>
            <p class="text-sm text-base-content/70">{{ $reasonOf($latest) }}, {{ $latest->created_at->format('d/m/Y H:i') }}</p>
            @include('twin::nodes._basis', ['snapshot' => $latest])
            @include('twin::nodes._record', ['snapshot' => $latest, 'withBasis' => false])
        </section>
        @endif

        @if ($earlier->isNotEmpty())
        <section class="card bg-base-100 border border-base-200 p-5" aria-labelledby="history">
            <h2 id="history" class="font-semibold">Kết quả trước đây</h2>
            <ol class="divide-y divide-base-200 text-sm">
                @foreach ($earlier as $snapshot)
                <li class="py-3">
                    <p class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <strong>{{ $snapshot->levelLabel() }}</strong>
                        <span class="grow">{{ $reasonOf($snapshot) }}</span>
                        <span class="text-base-content/70 whitespace-nowrap">{{ $snapshot->created_at->format('d/m/Y H:i') }}</span>
                    </p>
                    @include('twin::nodes._record', ['withBasis' => true])
                </li>
                @endforeach
            </ol>
        </section>
        @endif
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
