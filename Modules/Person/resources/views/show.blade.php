@extends('layouts.backend')
@section('title', $person->legal_name)

@section('content')
<div class="max-w-3xl">
    <a href="{{ route('backend.persons.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Person</a>

    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <h1 class="text-2xl font-bold text-base-content">{{ $person->legal_name }}</h1>
                <span class="badge {{ $person->status->badgeClass() }}">{{ $person->status->label() }}</span>
            </div>
            <p class="text-sm text-base-content/50">{{ $person->email }} @if($person->phone) · {{ $person->phone }} @endif</p>
        </div>
        <div class="flex items-center gap-2">
            @can('update', $person)
            <a href="{{ route('backend.persons.edit', $person) }}" class="btn btn-ghost btn-sm">Sửa</a>
            @if($person->status->value !== 'archived')
            <form method="POST" action="{{ route('backend.persons.destroy', $person) }}" onsubmit="return confirm('Lưu trữ hồ sơ này? Sẽ bị chặn nếu còn assignment active.')">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-error btn-outline btn-sm">Lưu trữ</button>
            </form>
            @endif
            @endcan
            @if(!$person->user_id)
            <a href="{{ route('backend.invitations.create') }}" class="btn btn-primary btn-sm">Mời sử dụng hệ thống</a>
            @endif
        </div>
    </div>

    @if($duplicates->isNotEmpty())
    <div class="alert alert-warning mb-4 text-sm">
        ⚠ Nghi trùng với {{ $duplicates->count() }} person khác (email/phone/national_id giống) — SRS01-BR-008: không tự merge, cần review thủ công.
        <ul class="list-disc list-inside mt-1">
            @foreach($duplicates as $d)
                <li><a href="{{ route('backend.persons.show', $d) }}" class="link">{{ $d->legal_name }} ({{ $d->email }})</a></li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
        <div class="bg-base-100 border border-base-200 rounded-xl p-4">
            <h2 class="text-sm font-semibold text-base-content/60 mb-2">Tài khoản</h2>
            @if($person->user)
                <p class="text-sm">{{ $person->user->name }}</p>
                <span class="badge {{ $person->user->lifecycle_status?->badgeClass() ?? 'badge-ghost' }} badge-sm mt-1">{{ $person->user->lifecycle_status?->label() ?? '—' }}</span>
            @else
                <p class="text-sm text-base-content/40">Chưa có tài khoản đăng nhập.</p>
            @endif
        </div>
        <div class="bg-base-100 border border-base-200 rounded-xl p-4">
            <h2 class="text-sm font-semibold text-base-content/60 mb-2">Nguồn dữ liệu</h2>
            <p class="text-sm">{{ $person->source->label() }}</p>
        </div>
    </div>

    <div class="bg-base-100 border border-base-200 rounded-xl p-4">
        <h2 class="text-sm font-semibold text-base-content/60 mb-3">Assignment ({{ $person->assignments->count() }})</h2>
        @forelse($person->assignments as $a)
            <div class="flex items-center justify-between text-sm py-1.5 border-b border-base-200 last:border-0">
                <div>
                    <span class="font-medium">{{ $a->position->title }}</span>
                    <span class="text-base-content/50">— {{ $a->position->department?->name }}</span>
                    @if($a->is_primary)<span class="badge badge-primary badge-xs ml-1">Primary</span>@endif
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-xs text-base-content/50">{{ $a->start_date?->format('d/m/Y') }} → {{ $a->end_date?->format('d/m/Y') ?? '—' }}</span>
                    <span class="badge {{ $a->status->badgeClass() }} badge-xs">{{ $a->status->label() }}</span>
                </div>
            </div>
        @empty
            <p class="text-sm text-base-content/40">Chưa có assignment nào.</p>
        @endforelse
    </div>
</div>
@endsection
