@extends('layouts.backend')
@section('title', 'Hồ sơ vị trí — ' . $roleProfile->positionName() . ' ' . $roleProfile->version)

@section('crumb', $roleProfile->positionName())

@section('content')
@php
    use Modules\RoleProfile\Enums\IssueStatus;
    use Modules\RoleProfile\Enums\RoleProfileStatus;

    $issued      = $roleProfile->published_snapshot; // tên gọi lúc ban hành; null ở bản nháp và bản ban hành trước khi có bản chụp
    $code        = $issued ? $roleProfile->position_code_snapshot : $roleProfile->jobPosition->code;
    $editable    = $roleProfile->isDraft(); // bản đã ban hành chỉ để xem
    $openIssues  = $roleProfile->issues->where('status', IssueStatus::Open);
    $flagged     = $openIssues->pluck('field')->filter()->values();
    $unconfirmed = $roleProfile->requirements->whereNull('confirmed_at')->count();
    $hasScope    = filled($roleProfile->responsibility_scope) && filled($roleProfile->job_description);

    // Thứ tự tab là thứ tự làm việc. state: ok = xong, todo = còn việc.
    $tabs = array_filter([
        'ra-soat'   => $roleProfile->issues->isEmpty() ? null : ['label' => 'Rà soát', 'view' => '_issues', 'count' => $openIssues->count() ?: null, 'ok' => $openIssues->isEmpty()],
        'mo-ta'     => ['label' => 'Mô tả công việc', 'view' => '_description', 'count' => null, 'ok' => $hasScope],
        'nhiem-vu'  => ['label' => 'Nhiệm vụ', 'view' => '_tasks', 'count' => $roleProfile->tasks->count(), 'ok' => $roleProfile->tasks->isNotEmpty()],
        'nang-luc'  => ['label' => 'Năng lực', 'view' => '_competencies', 'count' => $roleProfile->competencies->count(), 'ok' => $roleProfile->competencies->isNotEmpty()],
        'dieu-kien' => ['label' => 'Điều kiện đầu vào', 'view' => '_requirements', 'count' => $roleProfile->requirements->count(), 'ok' => $roleProfile->requirements->isNotEmpty() && ! $unconfirmed],
        'ban-hanh'  => ['label' => 'Ban hành', 'view' => '_publish', 'count' => null, 'ok' => $roleProfile->status !== RoleProfileStatus::Draft],
    ]);
@endphp

<div x-data="{
        tab: '', keys: @js(array_keys($tabs)), store: 'role-profile-tab:{{ $roleProfile->id }}',
        init() {
            const hash = location.hash.slice(1), last = @js($errors->any()) ? sessionStorage.getItem(this.store) : null;
            this.show([hash, last, @js($openIssues->isNotEmpty() ? 'ra-soat' : 'mo-ta')].find(key => this.keys.includes(key)));
        },
        show(key) {
            if (!this.keys.includes(key)) return;
            this.tab = key;
            sessionStorage.setItem(this.store, key);
            history.replaceState(null, '', '#' + key);
            this.$nextTick(() => { const nav = this.$refs.nav, item = nav.querySelector('[aria-current]'); if (item) nav.scrollLeft = item.offsetLeft - nav.offsetLeft - 16; });
        },
        // Chỉ cuộn khi thanh tab đã trôi khỏi màn hình.
        go(key) { this.show(key); this.$nextTick(() => this.$refs.nav.getBoundingClientRect().top < 0 && this.$refs.nav.scrollIntoView({ block: 'start' })); },
    }" @hashchange.window="show(location.hash.slice(1))">

    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold">{{ $roleProfile->positionName() }}</h1>
            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-base-content/70 mt-1">
                <span class="badge badge-sm {{ $roleProfile->status->badgeClass() }}">{{ $roleProfile->status->label() }}</span>
                @if ($versions->count() > 1)
                <span class="w-56"><select aria-label="Phiên bản" class="select select-bordered select-sm w-full ts-init" onchange="location.href = this.value">
                    @foreach ($versions as $item)<option value="{{ route('backend.role-profiles.edit', $item) }}" @selected($item->id === $roleProfile->id)>{{ $item->version }} · {{ $item->status->label() }}</option>@endforeach
                </select></span>
                @else
                <span>{{ $roleProfile->version }}</span>
                @endif
                @if ($code)<span class="font-mono">{{ $code }}</span>@endif
                <span>{{ $issued['organization']['name'] ?? $roleProfile->organization?->name }}</span>
            </p>
            @if ($roleProfile->source_reference)<p class="text-sm text-base-content/70 mt-1">Nguồn: {{ $roleProfile->source_reference }}</p>@endif
            @if ($roleProfile->change_reason)<p class="text-sm text-base-content/70 mt-1">{{ $roleProfile->source ? "Chép từ {$roleProfile->source->version}" : 'Phiên bản mới' }}{{ $roleProfile->creator ? ", {$roleProfile->creator->name} tạo" : '' }} ngày {{ $roleProfile->created_at->format('d/m/Y') }}. Lý do: {{ $roleProfile->change_reason }}</p>@endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($draft && $draft->id !== $roleProfile->id)
            <a href="{{ route('backend.role-profiles.edit', $draft) }}" class="btn btn-primary btn-sm">Mở bản nháp {{ $draft->version }}</a>
            @elseif (! $draft)
            <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('new-version').showModal()">Tạo phiên bản mới</button>
            @endif
            <a href="{{ route('backend.role-profiles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
        </div>
    </div>

    @if ($errors->any())
    <div role="alert" class="alert alert-error py-2 px-4 mb-4 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @if ($roleProfile->status !== RoleProfileStatus::Draft)
    <div class="alert py-2 px-4 mb-4 text-sm">Phiên bản này {{ $roleProfile->status === RoleProfileStatus::Active ? 'đang hiệu lực' : 'đã thu hồi' }}. {{ $draft ? "Nội dung mới đang soạn ở bản nháp {$draft->version}." : 'Muốn đổi nội dung, hãy tạo phiên bản mới.' }}</div>
    @endif

    <nav x-ref="nav" aria-label="Các phần của hồ sơ" class="flex overflow-x-auto bg-base-100 border border-base-200 rounded-box mb-4 px-2">
        @foreach ($tabs as $key => $item)
        <a href="#{{ $key }}" @click.prevent="go('{{ $key }}')" :aria-current="tab === '{{ $key }}' ? 'step' : null"
           :class="tab === '{{ $key }}' ? 'border-primary font-semibold' : 'border-transparent text-base-content/70 hover:text-base-content'"
           class="relative flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-3 text-sm">
            <span class="size-2 rounded-full {{ $item['ok'] ? 'bg-success' : 'bg-warning' }}" aria-hidden="true"></span>
            {{ $item['label'] }}<span class="sr-only">{{ $item['ok'] ? '(xong)' : '(còn việc)' }}</span>
            @if ($item['count'] !== null)<span class="badge badge-sm badge-ghost">{{ $item['count'] }}</span>@endif
        </a>
        @endforeach
    </nav>

    @foreach ($tabs as $key => $item)
    <section x-show="tab === '{{ $key }}'" x-cloak aria-label="{{ $item['label'] }}" class="card bg-base-100 border border-base-200">
        <div class="card-body p-4 sm:p-6">
            @include('roleprofile::role-profiles.' . $item['view'])
        </div>
    </section>
    @endforeach
</div>

@if (! $draft)
<dialog id="new-version" class="modal" @if ($errors->has('change_reason')) x-data x-init="$el.showModal()" @endif>
    <div class="modal-box max-w-md">
        <h3 class="font-bold text-lg">Tạo phiên bản v{{ $nextNo }}</h3>
        <p class="py-2 text-sm">Bản nháp mới chép nội dung của {{ $base->version }} ({{ mb_strtolower($base->status->label()) }}) và các điểm chưa rà soát. {{ $base->version }} giữ nguyên cho đến khi bản mới được ban hành. Điều kiện đầu vào phải xác nhận lại.</p>
        <form method="POST" action="{{ route('backend.role-profiles.new-version', $roleProfile) }}">@csrf
            <label for="change_reason" class="text-xs font-medium">Lý do tạo phiên bản mới</label>
            <textarea id="change_reason" name="change_reason" rows="3" maxlength="500" required placeholder="VD: Thêm nhiệm vụ chuyển đổi số theo Quyết định…" class="textarea textarea-bordered textarea-sm w-full mt-1">{{ old('change_reason') }}</textarea>
            @error('change_reason')<p class="text-error text-xs mt-1">{{ $message }}</p>@enderror
            <div class="modal-action mt-4">
                <button class="btn btn-primary btn-sm">Tạo bản nháp</button>
                <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Hủy</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>Đóng</button></form>
</dialog>
@endif
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite([
        'resources/js/modules/tom-select.js',
        'resources/js/modules/flatpickr.js',
        'Modules/RoleProfile/resources/assets/js/role-profile.js',
        'resources/js/modules/form-selects.js',
    ], 'build/backend')
@endpush
