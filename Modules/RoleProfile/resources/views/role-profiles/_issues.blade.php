{{-- Chỗ nghi sai trong văn bản nguồn, đánh dấu lúc nạp. Mỗi điểm: đang ghi gì, giữ hay sửa. --}}
@php
    [$open, $done] = $roleProfile->issues->partition(fn ($issue) => $issue->status === \Modules\RoleProfile\Enums\IssueStatus::Open);
    $open  = $open->sortBy(fn ($issue) => array_search($issue->severity, \Modules\RoleProfile\Enums\IssueSeverity::cases(), true));
    $scale = \Modules\CompetencyFramework\Enums\ProficiencyScale::class;
    $after = collect($tabs)->except('ra-soat')->search(fn ($item) => ! $item['ok']);
@endphp
<div class="flex flex-wrap items-baseline justify-between gap-x-4">
    <h2 class="font-semibold text-lg">Điểm cần rà soát</h2>
    <span class="text-sm text-base-content/70">Đã xử lý {{ $done->count() }}/{{ $roleProfile->issues->count() }}</span>
</div>
@if($open->isEmpty())
<p class="text-sm">Đã xử lý hết.@if($after) <button type="button" class="link link-primary" @click="go('{{ $after }}')">Sang {{ $tabs[$after]['label'] }}</button>@endif</p>
@else
<p class="text-sm text-base-content/70 max-w-prose">Đây là những chỗ văn bản gốc có thể ghi sai hoặc thiếu. Với từng chỗ, mở văn bản gốc đối chiếu rồi chọn giữ hoặc sửa. Xử lý hết thì hồ sơ mới cho hiệu lực được.</p>
@endif

<ol class="divide-y divide-base-200">
    @foreach($open as $issue)
    @php
        $same    = $repeated[$issue->issue_key] ?? 1;
        $isLevel = str_starts_with((string) $issue->field, 'competencies.');
        $current = $issue->currentText($roleProfile);
        $quote   = $issue->field ? $issue->original_text : null;
        // Đã có người sửa tay ở tab khác nên không còn đoạn trích để thay.
        $gone    = ! $isLevel && $issue->field !== 'position.code' && $quote && ! str_contains((string) $current, $quote);
        $canEdit = $issue->field && ! $gone;
        $draft   = $issue->suggestion ?? ($isLevel ? $current ?? '2 đến 3' : $quote);
        $keep    = match (true) {
            ! $issue->field          => 'Đã kiểm tra',
            $gone                    => 'Đóng điểm này',
            $isLevel && ! $current   => 'Để trống',
            $isLevel                 => 'Giữ mức này',
            default                  => 'Giữ nguyên văn',
        };
        $keepNote = match (true) {
            ! $issue->field => 'Điểm này được đóng, nội dung hồ sơ không đổi.',
            $gone           => 'Hồ sơ đã được sửa, không còn đoạn này. Chỉ đóng điểm rà soát.',
            default         => 'Xác nhận văn bản ghi đúng. Điểm này được đóng.',
        };
        $subject  = $isLevel ? $roleProfile->competencies->first(fn ($item) => $item->competency?->code === substr($issue->field, 13))?->competency->name : null;
        $editNote = $isLevel ? 'Mức trong hồ sơ đổi theo lựa chọn này.' : ($quote ? 'Chỉ thay đúng đoạn trích ở trên, phần còn lại giữ nguyên.' : 'Nội dung này được ghi vào hồ sơ.');
    @endphp
    <li class="py-4 text-sm" x-data="{ open: '', levels: @js($isLevel ? $draft : '') }">
        <form method="POST" action="{{ route('backend.role-profiles.issues.update', [$roleProfile, $issue]) }}">
            @csrf @method('PUT')
            <h3 class="font-medium">{{ $loop->iteration }}. {{ $subject ? $subject . ': ' . mb_lcfirst($issue->kind) : $issue->kind }}</h3>
            <p class="max-w-prose">{{ $issue->displayNote() }}</p>
            <p class="text-base-content/70">Văn bản gốc: {{ $issue->location }}{{ $issue->source_page ? ", trang {$issue->source_page}" : '' }}.</p>
            @if($isLevel)
            <p class="mt-2">Hồ sơ đang ghi{{ $current ? ':' : ' trống, chưa có mức nào.' }}</p>
            @if($current)@include('roleprofile::role-profiles._levels', ['min' => (int) $current, 'max' => (int) mb_substr($current, -1)])@endif
            @elseif($quote)
            <p class="mt-1 break-words max-w-prose">Đang ghi: <q>{{ $quote }}</q>@if($issue->suggestion)<br>Gợi ý sửa: <q>{{ $issue->suggestion }}</q>@endif</p>
            @endif

            <div class="flex flex-wrap gap-2 mt-3" x-show="open === ''">
                <button type="button" class="btn btn-outline btn-sm" @click="open = 'kept'">{{ $keep }}</button>
                @if($canEdit)<button type="button" class="btn btn-outline btn-sm" @click="open = 'changed'">{{ $isLevel ? 'Chọn mức khác' : 'Sửa đoạn này' }}</button>@endif
                @if($issue->tab())<button type="button" class="btn btn-ghost btn-sm" @click="go('{{ $issue->tab() }}')">Xem tab {{ $tabs[$issue->tab()]['label'] }}</button>@endif
            </div>

            <div x-show="open !== ''" x-cloak class="mt-3 border border-base-300 rounded-box p-4 space-y-3 max-w-3xl">
                <p x-text="open === 'kept' ? @js($keepNote) : @js($editNote)"></p>
                @if($canEdit)
                <div class="flex flex-col {{ $isLevel ? 'gap-2 max-w-md' : '' }}" x-show="open === 'changed'"><label for="new-{{ $issue->id }}" class="text-xs font-medium mb-1">{{ $isLevel ? 'Mức đúng' : ($quote ? 'Thay bằng' : 'Nội dung') }}</label>
                    @if($isLevel)
                    <select id="new-{{ $issue->id }}" name="new_text" x-model="levels" class="select select-bordered select-sm w-full ts-init">@include('roleprofile::role-profiles._level_options', ['selected' => $draft])</select>
                    @include('roleprofile::role-profiles._levels', ['live' => 'levels'])
                    @elseif(mb_strlen((string) $draft) > 80)
                    <textarea id="new-{{ $issue->id }}" name="new_text" rows="3" maxlength="5000" class="textarea textarea-bordered textarea-sm w-full">{{ $draft }}</textarea>
                    @else
                    <input id="new-{{ $issue->id }}" name="new_text" value="{{ $draft }}" maxlength="5000" class="input input-bordered input-sm w-full">
                    @endif
                </div>
                @endif
                <label class="flex flex-col"><span class="text-xs font-medium mb-1">Căn cứ (có thể để trống)</span>
                    <input name="resolution_note" maxlength="500" placeholder="VD: Công văn, ý kiến của người có thẩm quyền" class="input input-bordered input-sm w-full"></label>
                @if($same > 1)<label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="everywhere" value="1" class="checkbox checkbox-sm"> Áp dụng luôn cho {{ $same - 1 }} hồ sơ khác có cùng điểm này</label>@endif
                <div class="flex gap-2">
                    <button name="outcome" :value="open" class="btn btn-primary btn-sm">Xác nhận</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="open = ''">Hủy</button>
                </div>
            </div>
        </form>
    </li>
    @endforeach
</ol>

@if($done->isNotEmpty())
<details class="mt-3">
    <summary class="cursor-pointer text-sm">Đã xử lý {{ $done->count() }} điểm</summary>
    <ul class="mt-2 space-y-2 text-sm">
        @foreach($done as $issue)
        <li class="border-l-2 border-base-300 pl-3 break-words">
            {{ $issue->status->label() }}: {{ $issue->location }}@if($issue->original_text), <q>{{ str_starts_with((string) $issue->field, 'competencies.') ? $scale::range($issue->original_text) : $issue->original_text }}</q>@endif @if($issue->new_text) → <q>{{ str_starts_with((string) $issue->field, 'competencies.') ? $scale::range($issue->new_text) : $issue->new_text }}</q>@endif
            <div class="text-base-content/60">{{ $issue->resolver?->name }}, {{ $issue->resolved_at?->format('d/m/Y H:i') }}@if($issue->resolution_note). {{ $issue->resolution_note }}@endif</div>
        </li>
        @endforeach
    </ul>
</details>
@endif
