@extends('layouts.backend')
@section('title', $openDecision->code . ' — Open Decision')

@section('content')
<div class="max-w-4xl">
    <a href="{{ route('backend.open-decisions.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Quay lại Register</a>

    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <h1 class="text-2xl font-bold text-base-content font-mono">{{ $openDecision->code }}</h1>
                <span class="badge {{ $openDecision->priority_band->badgeClass() }}">{{ $openDecision->priority_band->label() }}</span>
                <span class="badge {{ $openDecision->status->badgeClass() }}">{{ $openDecision->status->label() }}</span>
            </div>
            <p class="text-base text-base-content/80">{{ $openDecision->question }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
        <div class="bg-base-100 border border-base-200 rounded-xl p-4">
            <h2 class="text-sm font-semibold text-base-content/60 mb-2">Thông tin Register</h2>
            <dl class="text-sm space-y-1.5">
                <div class="flex justify-between"><dt class="text-base-content/50">Nguồn</dt><dd>{{ $openDecision->register_source->label() }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Owner đề xuất</dt><dd>{{ $openDecision->owner_label ?: '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Hạn chốt</dt><dd>{{ $openDecision->deadline_label ?: '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Việc bị chặn</dt><dd class="text-right">{{ $openDecision->blocked_work_items ?: '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Nguồn tài liệu</dt><dd class="text-right text-xs">{{ $openDecision->source_doc_ref ?: '—' }}</dd></div>
            </dl>
        </div>

        <div class="bg-base-100 border border-base-200 rounded-xl p-4">
            <h2 class="text-sm font-semibold text-base-content/60 mb-2">Phương án đề xuất</h2>
            @if($openDecision->options)
                <ul class="text-sm list-disc list-inside space-y-1">
                    @foreach($openDecision->options as $option)
                        <li>{{ $option }}</li>
                    @endforeach
                </ul>
            @else
                <p class="text-sm text-base-content/40">Không có phương án được gợi ý sẵn.</p>
            @endif
        </div>
    </div>

    {{-- ── Decision log (append-only history) ───────────────────────────── --}}
    <div class="bg-base-100 border border-base-200 rounded-xl p-4 mb-6">
        <h2 class="text-sm font-semibold text-base-content/60 mb-3">Decision Log (append-only)</h2>
        @forelse($openDecision->logEntries as $entry)
            <div class="border-l-2 border-success/40 pl-3 py-1.5 mb-2">
                <p class="text-sm font-medium">{{ $entry->chosen_option }}</p>
                @if($entry->rationale)
                    <p class="text-xs text-base-content/60 mt-0.5">{{ $entry->rationale }}</p>
                @endif
                <p class="text-xs text-base-content/40 mt-1">
                    {{ $entry->decidedByUser?->name ?? 'Không rõ' }} · {{ $entry->decided_at->format('d/m/Y H:i') }}
                </p>
            </div>
        @empty
            <p class="text-sm text-base-content/40">Chưa có quyết định nào được ghi nhận.</p>
        @endforelse
    </div>

    {{-- ── Record decision form ─────────────────────────────────────────── --}}
    @can('decide', $openDecision)
    <div class="bg-base-100 border border-base-200 rounded-xl p-4">
        <h2 class="text-sm font-semibold text-base-content/60 mb-3">
            {{ $openDecision->status->value === 'decided' ? 'Chốt lại (supersede)' : 'Chốt quyết định' }}
        </h2>
        <form method="POST" action="{{ route('backend.open-decisions.decide', $openDecision) }}" class="space-y-3">
            @csrf
            <div class="form-control">
                <label class="label label-text text-sm">Phương án đã chọn</label>
                @if($openDecision->options)
                    <select name="chosen_option" class="select select-bordered select-sm w-full" required>
                        <option value="">— Chọn phương án —</option>
                        @foreach($openDecision->options as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="text" name="chosen_option" class="input input-bordered input-sm w-full" required>
                @endif
                @error('chosen_option')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
            </div>
            <div class="form-control">
                <label class="label label-text text-sm">Lý do / rationale (tùy chọn)</label>
                <textarea name="rationale" rows="2" class="textarea textarea-bordered textarea-sm w-full"></textarea>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Ghi nhận quyết định</button>
        </form>
    </div>
    @endcan
</div>
@endsection
