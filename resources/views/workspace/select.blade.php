@extends('layouts.auth')

@section('title', 'Chọn không gian làm việc')

@section('content')
<div class="w-full max-w-md">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body gap-4">

            <div class="text-center">
                <h1 class="text-xl font-bold">Chọn không gian làm việc</h1>
                <p class="text-base-content/60 text-sm mt-1">Bạn đang có nhiều tư cách đang hoạt động. Chọn một để tiếp tục.</p>
            </div>

            @if ($errors->any())
                <div class="alert alert-error text-sm">
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="flex flex-col gap-2">
                @foreach ($memberships as $membership)
                    <form method="POST" action="{{ route('workspace.select.store') }}">
                        @csrf
                        <input type="hidden" name="membership_id" value="{{ $membership->id }}">
                        <button type="submit" class="btn btn-outline w-full justify-between normal-case">
                            <span>{{ $membership->organization->name }}</span>
                            <span class="badge badge-ghost">{{ $membership->role->name }}</span>
                        </button>
                    </form>
                @endforeach
            </div>

        </div>
    </div>
</div>
@endsection
