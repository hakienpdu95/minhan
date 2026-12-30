@extends('layouts.backend')
@section('title', 'Ứng viên ' . $candidate->code)

@section('crumb', $candidate->code)

@section('content')
@php($profile = $candidate->roleProfile)
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold">Ứng viên {{ $candidate->code }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $profile->jobPosition?->name }} {{ $profile->version }} · {{ $profile->organization?->name }} · dự tuyển ngày {{ $candidate->applied_on->format('d/m/Y') }}</p>
    </div>
    <div class="flex gap-2">
        <form method="POST" action="{{ route('backend.candidates.destroy', $candidate) }}" onsubmit="return confirm('Xóa ứng viên này cùng thông tin khai và kết luận?')">@csrf @method('DELETE')
            <button class="btn btn-ghost btn-sm text-error">Xóa</button></form>
        <a href="{{ route('backend.candidates.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
    </div>
</div>
@include('backend.candidates._messages')

<div class="card bg-base-100 shadow-sm border border-base-200 mb-5"><div class="card-body p-4 gap-3">
    <div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold">Đối chiếu điều kiện đầu vào</h2>@include('backend.candidates._counts')</div>
    <p class="text-xs text-base-content/70">Tính tại ngày dự tuyển. Số đếm chỉ gồm điều kiện bắt buộc; đạt một điều kiện tương đương là đạt điều kiện gốc. Quyết định tuyển thuộc về người có thẩm quyền.</p>
    @if ($unconfirmed)<p class="text-sm">Còn {{ $unconfirmed }} điều kiện chưa xác nhận nên chưa đối chiếu. <a class="link link-primary" href="{{ route('backend.role-profiles.edit', $profile) }}#dieu-kien">Mở hồ sơ vị trí</a></p>@endif
    @forelse ($groups as $group)
    <div class="border border-base-300 rounded-box p-3">
        @foreach ($group['rows'] as $row)
        @php($item = $row['requirement'])
        <div @class(['mt-3 pt-3 border-t border-base-200 pl-4' => ! $loop->first])>
            <div class="flex flex-wrap items-start gap-2 text-sm">
                <span class="badge badge-sm {{ $row['outcome']->badgeClass() }}">{{ $row['outcome']->label() }}</span>
                <span class="font-medium grow basis-60">{{ $item->summary() }}</span>
                <span class="text-xs text-base-content/70">{{ $item->type->label() }} · {{ $item->level->label() }}</span>
            </div>
            <p class="text-sm mt-1">{{ $row['reason'] }}</p>
            @if ($row['review'])
            <p class="text-sm mt-1">{{ $row['stale'] ? 'Kết luận cũ, không còn dùng vì thông tin đã đổi' : 'Người xem kết luận' }}: <b>{{ $row['review']->outcome->label() }}</b>, {{ $row['review']->reviewer->name }} {{ $row['review']->updated_at->format('d/m/Y H:i') }}. {{ $row['review']->note }}</p>
            @endif
            <details class="mt-1 text-sm" @if ($row['outcome'] === \App\Enums\RequirementOutcome::Review && ! $row['review']) open @endif>
                <summary class="cursor-pointer text-xs">{{ $row['review'] ? 'Đổi kết luận' : 'Người xem kết luận' }}</summary>
                <form method="POST" action="{{ route('backend.candidates.review', [$candidate, $item]) }}" class="flex flex-wrap items-end gap-2 mt-2">@csrf @method('PUT')
                    <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                    <label class="flex flex-col grow basis-60"><span class="text-xs font-medium mb-1">Lý do</span>
                        <input name="note" maxlength="500" class="input input-bordered input-sm w-full"></label>
                    <button name="outcome" value="met" class="btn btn-outline btn-sm">Đạt</button>
                    <button name="outcome" value="missing" class="btn btn-outline btn-sm">Thiếu</button>
                    @if ($row['review'])<button name="outcome" value="" class="btn btn-ghost btn-sm">Bỏ kết luận</button>@endif
                </form>
            </details>
        </div>
        @endforeach
        @if (count($group['rows']) > 1)<p class="text-sm mt-3 pt-3 border-t border-base-200">Kết quả chung: <span class="badge badge-sm {{ $group['outcome']->badgeClass() }}">{{ $group['outcome']->label() }}</span></p>@endif
    </div>
    @empty
    <p class="text-sm">Vị trí chưa có điều kiện nào được xác nhận.</p>
    @endforelse
</div></div>

<div class="card bg-base-100 shadow-sm border border-base-200" x-data="{ type: @js(old('type', 'education')) }"><div class="card-body p-4 gap-3">
    <h2 class="font-semibold">Thông tin ứng viên khai</h2>
    <div class="overflow-x-auto"><table class="table table-sm">
        <thead><tr><th>Loại</th><th>Nội dung</th><th>Từ ngày</th><th>Đến ngày</th><th></th></tr></thead>
        <tbody>
            @forelse ($candidate->qualifications as $item)
            <tr><td class="whitespace-nowrap">{{ $item->type->label() }}</td><td class="min-w-48">{{ $item->summary() }}</td><td>{{ $item->starts_on?->format('d/m/Y') }}</td><td>{{ $item->ends_on?->format('d/m/Y') }}</td>
                <td class="text-right"><form method="POST" action="{{ route('backend.candidates.qualifications.destroy', [$candidate, $item]) }}" onsubmit="return confirm('Xóa dòng này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs text-error">Xóa</button></form></td></tr>
            @empty
            <tr><td colspan="5" class="text-center py-6 text-base-content/70">Chưa khai gì.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <form method="POST" action="{{ route('backend.candidates.qualifications.store', $candidate) }}" class="grid gap-3 sm:grid-cols-4 items-end border-t border-base-200 pt-3">@csrf
        <div class="flex flex-col min-w-0"><label for="req-type" class="text-xs font-medium mb-1">Loại</label>
            <select id="req-type" name="type" x-model="type" class="select select-bordered select-sm w-full ts-init">
                @foreach (\Modules\RoleProfile\Enums\RequirementType::declarable() as $case)<option value="{{ $case->value }}" @selected(old('type', 'education') === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></div>
        @include('backend.candidates._fields')
        <label class="flex flex-col"><span class="text-xs font-medium mb-1" x-text="type === 'experience' ? 'Bắt đầu làm' : 'Ngày cấp'"></span>
            <input type="date" name="starts_on" value="{{ old('starts_on') }}" max="{{ $candidate->applied_on->toDateString() }}" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col" x-show="type !== 'education'"><span class="text-xs font-medium mb-1" x-text="type === 'experience' ? 'Thôi làm (trống là đang làm)' : 'Hết hạn (nếu có)'"></span>
            <input type="date" name="ends_on" value="{{ old('ends_on') }}" class="input input-bordered input-sm w-full"></label>
        <button class="btn btn-primary btn-sm">Thêm</button>
    </form>
</div></div>
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush
