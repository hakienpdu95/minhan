@extends('layouts.backend')
@section('title', 'Người tham gia — ' . $campaign->name)

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Người tham gia: {{ $campaign->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Theo dõi vòng đời onboarding — mời, chấp nhận, tham gia, hoàn thành</p>
    </div>
    <a href="{{ route('backend.campaigns.edit', $campaign) }}" class="btn btn-ghost btn-sm">Quay lại chiến dịch</a>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    <div class="card-body p-4">
        <p class="text-xs font-semibold text-base-content/50 uppercase tracking-wide mb-2">Mời thêm người tham gia</p>
        <form method="POST" action="{{ route('backend.campaigns.participants.store', $campaign) }}" class="flex gap-2">
            @csrf
            <input type="email" name="email" placeholder="email@congty.com" required
                   class="input input-bordered input-sm flex-1 @error('email') input-error @enderror">
            <button type="submit" class="btn btn-primary btn-sm">Gửi lời mời</button>
        </form>
        <p class="text-xs text-base-content/40 mt-1.5">Chỉ mời được người đã có tài khoản trong hệ thống.</p>
    </div>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Người tham gia</th>
                    <th>Trạng thái</th>
                    <th>Mời lúc</th>
                    <th>Phản hồi lúc</th>
                    <th>Đồng ý dữ liệu</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($participants as $p)
                <tr>
                    <td>
                        <p class="font-medium">{{ $p->person->user->name ?? '—' }}</p>
                        <p class="text-xs text-base-content/40">{{ $p->person->user->email ?? '' }}</p>
                    </td>
                    <td><span class="badge badge-sm {{ $p->status->badgeClass() }}">{{ $p->status->label() }}</span></td>
                    <td class="text-xs">{{ $p->invited_at?->format('d/m/Y H:i') }}</td>
                    <td class="text-xs">{{ $p->responded_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    <td class="text-xs">{{ $p->hasConsented() ? '✓ ' . $p->consented_at->format('d/m/Y') : '—' }}</td>
                    <td class="text-right">
                        @if($p->status->value === 'accepted')
                        <form method="POST" action="{{ route('backend.campaigns.participants.status', [$campaign, $p]) }}" class="inline">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="active">
                            <button type="submit" class="btn btn-ghost btn-xs">Đánh dấu đang tham gia</button>
                        </form>
                        @endif
                        @if($p->status->value === 'active')
                        <form method="POST" action="{{ route('backend.campaigns.participants.status', [$campaign, $p]) }}" class="inline">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="completed">
                            <button type="submit" class="btn btn-ghost btn-xs">Đánh dấu hoàn thành</button>
                        </form>
                        @endif
                        @if(in_array($p->status->value, ['invited', 'accepted', 'active']))
                        <form method="POST" action="{{ route('backend.campaigns.participants.status', [$campaign, $p]) }}" class="inline"
                              onsubmit="return confirm('Rút người này khỏi chiến dịch?');">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="withdrawn">
                            <button type="submit" class="btn btn-ghost btn-xs text-error">Rút lui</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-base-content/40 py-6">Chưa có ai được mời.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $participants->links() }}</div>
</div>

@endsection
