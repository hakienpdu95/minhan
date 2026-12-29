@php([$open, $done] = $roleProfile->issues->partition(fn ($issue) => $issue->status === \Modules\RoleProfile\Enums\IssueStatus::Open))
<section id="ra-soat" class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body">
        <h2 class="font-semibold text-base-content">Điểm cần rà soát</h2>
        <p class="text-sm text-base-content/60 mb-3">
            {{ $open->isEmpty() ? 'Đã xử lý hết.' : "Còn {$open->count()} điểm. Xử lý hết mới cho hồ sơ có hiệu lực được." }}
        </p>

        <div class="space-y-3">
            @foreach($open as $issue)
            @php($same = $repeated[$issue->issue_key] ?? 1)
            <form method="POST" action="{{ route('backend.role-profiles.issues.update', [$roleProfile, $issue]) }}" class="border border-base-200 rounded-box p-4">
                @csrf @method('PUT')
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="badge badge-sm {{ $issue->severity->badgeClass() }}">{{ $issue->severity->label() }}</span>
                    <span class="font-medium">{{ $issue->kind }}</span>
                    <span class="text-base-content/60">{{ $issue->location }}@if($issue->source_page) · trang {{ $issue->source_page }}@endif</span>
                </div>
                <p class="text-sm mt-2">{{ $issue->note }}</p>
                @if($issue->original_text)<p class="text-sm mt-1 break-words">Nguyên văn: <q>{{ $issue->original_text }}</q></p>@endif

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 mt-3">
                    @if($issue->field)
                    <label class="form-control"><span class="label-text text-xs pb-1">Thay bằng</span>
                        <textarea name="new_text" rows="2" maxlength="5000" class="textarea textarea-bordered textarea-sm w-full">{{ $issue->suggestion ?? $issue->original_text }}</textarea></label>
                    @endif
                    <label class="form-control"><span class="label-text text-xs pb-1">Căn cứ hoặc ghi chú (không bắt buộc)</span>
                        <textarea name="resolution_note" rows="2" maxlength="500" class="textarea textarea-bordered textarea-sm w-full"></textarea></label>
                </div>
                <div class="flex flex-wrap items-center justify-end gap-2 mt-3">
                    @if($same > 1)
                    <label class="flex items-center gap-2 text-sm mr-auto cursor-pointer"><input type="checkbox" name="everywhere" value="1" class="checkbox checkbox-sm"> Áp dụng cho cả {{ $same }} hồ sơ có cùng điểm này</label>
                    @endif
                    <button name="outcome" value="kept" class="btn btn-ghost btn-sm">Giữ như hiện tại</button>
                    @if($issue->field)<button name="outcome" value="changed" class="btn btn-primary btn-sm">Sửa</button>@endif
                </div>
            </form>
            @endforeach
        </div>

        @if($done->isNotEmpty())
        <details class="mt-3">
            <summary class="cursor-pointer text-sm">Đã xử lý {{ $done->count() }} điểm</summary>
            <ul class="mt-2 space-y-2 text-sm">
                @foreach($done as $issue)
                <li class="border-l-2 border-base-300 pl-3 break-words">
                    {{ $issue->status->label() }}: {{ $issue->location }}@if($issue->original_text), <q>{{ $issue->original_text }}</q>@endif @if($issue->new_text) → <q>{{ $issue->new_text }}</q>@endif
                    <div class="text-base-content/60">{{ $issue->resolver?->name }}, {{ $issue->resolved_at?->format('d/m/Y H:i') }}@if($issue->resolution_note). {{ $issue->resolution_note }}@endif</div>
                </li>
                @endforeach
            </ul>
        </details>
        @endif
    </div>
</section>
