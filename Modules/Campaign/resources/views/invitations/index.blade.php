@extends('layouts.backend')
@section('title', 'Lời mời tham gia chiến dịch')

@section('content')

<div class="mb-6">
    <h1 class="text-2xl font-bold text-base-content">Lời mời tham gia chiến dịch</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Việc tham gia hoàn toàn tự nguyện — bạn có thể chấp nhận hoặc từ chối</p>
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

<div class="space-y-4">
    @forelse($invitations as $invitation)
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body">
            <h2 class="card-title text-base">{{ $invitation->campaign->name }}</h2>
            @if($invitation->campaign->description)
            <p class="text-sm text-base-content/60">{{ $invitation->campaign->description }}</p>
            @endif

            <div class="alert alert-warning py-2 px-3 text-xs mt-2">
                Việc chấp nhận đồng nghĩa bạn đồng ý cho hệ thống xử lý dữ liệu minh chứng/năng lực của bạn
                phục vụ mục đích của chiến dịch này.
            </div>

            <div class="flex gap-2 mt-3">
                <form method="POST" action="{{ route('backend.campaign-invitations.respond', $invitation) }}">
                    @csrf
                    <input type="hidden" name="decision" value="accept">
                    <input type="hidden" name="consent_version" value="v1">
                    <button type="submit" class="btn btn-primary btn-sm">Chấp nhận tham gia</button>
                </form>
                <form method="POST" action="{{ route('backend.campaign-invitations.respond', $invitation) }}"
                      onsubmit="return confirm('Từ chối lời mời này?');">
                    @csrf
                    <input type="hidden" name="decision" value="decline">
                    <button type="submit" class="btn btn-ghost btn-sm">Từ chối</button>
                </form>
            </div>
        </div>
    </div>
    @empty
    <div class="card bg-base-100 border border-dashed border-base-300">
        <div class="card-body py-10 text-center text-base-content/40">Bạn không có lời mời nào đang chờ.</div>
    </div>
    @endforelse
</div>

@endsection
