@extends('layouts.backend')
@section('title', 'Kỳ báo cáo')

@section('content')
@include('backend.partials.data-process')
@php
    $suggested = (collect($presets)->first(fn ($item) => $item['ends_on'] >= today()->toDateString()) ?? $presets[0] ?? null)['code'] ?? null; // không gợi ý kỳ đã qua
    $failed = old('code') !== null; // vừa lập kỳ không thành công: mở lại đúng những gì đã nhập
@endphp
<div x-data="{ adding: @js($failed) }">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div class="max-w-2xl">
            <h1 class="text-2xl font-bold">Kỳ báo cáo</h1>
            <p class="text-sm text-base-content/70 mt-1">Mỗi kỳ gom số liệu lao động, tuyển dụng và đào tạo của {{ \App\Support\Wording::scopeInline() }} trong một khoảng thời gian. Kỳ được duyệt thì chốt số: số liệu giữ cố định để lập báo cáo và so sánh giữa các kỳ.</p>
        </div>
        @can('reporting_period.submit')<button type="button" class="btn btn-primary btn-sm" x-show="!adding" @click="adding = true">Lập kỳ mới</button>@endcan
    </div>

    @if ($errors->any())
    <div role="alert" class="alert alert-error py-2 px-4 mb-5 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    @can('reporting_period.submit')
    <form x-show="adding" x-cloak method="POST" action="{{ route('backend.reporting-periods.store') }}" class="card bg-base-100 border border-base-200 mb-5"
          x-data="{ presets: @js(array_column($presets, null, 'code')), pick: @js($failed || ! $presets ? 'other' : $suggested), get chosen() { return this.presets[this.pick] }, day: text => text.split('-').reverse().join('/') }">
        @csrf
        <div class="card-body p-4 sm:p-6 gap-4">
            <h2 class="font-semibold text-lg">Lập kỳ mới</h2>
            <div class="flex flex-wrap items-end gap-3">
                <div class="flex flex-col w-full sm:w-64"><label for="preset" class="text-xs font-medium mb-1">Kỳ cần lập</label>
                    <select id="preset" x-model="pick" class="select select-bordered select-sm w-full ts-init">
                        @foreach ($presets as $item)<option value="{{ $item['code'] }}" @selected(! $failed && $item['code'] === $suggested)>{{ $item['name'] }}</option>@endforeach
                        <option value="other" @selected($failed || ! $presets)>Khoảng thời gian khác</option>
                    </select></div>
                <template x-if="chosen">
                    <p class="text-sm text-base-content/70 h-8 flex items-center">
                        <span>Từ <span x-text="day(chosen.starts_on)"></span> đến <span x-text="day(chosen.ends_on)"></span>, mã <span class="font-mono" x-text="chosen.code"></span></span>
                        <template x-for="field in ['code', 'name', 'starts_on', 'ends_on']"><input type="hidden" :name="field" :value="chosen[field]"></template>
                    </p>
                </template>
                <fieldset x-show="!chosen" x-cloak :disabled="!!chosen" class="flex flex-wrap items-end gap-3 min-w-0">
                    <label class="flex flex-col w-full sm:w-64"><span class="text-xs font-medium mb-1">Tên kỳ</span>
                        <input name="name" value="{{ old('name') }}" required maxlength="255" placeholder="Điều tra bổ sung tháng 5/2027" class="input input-bordered input-sm w-full"></label>
                    <label class="flex flex-col w-36"><span class="text-xs font-medium mb-1">Mã kỳ</span>
                        <input name="code" value="{{ old('code') }}" required maxlength="30" placeholder="2027-T05" class="input input-bordered input-sm w-full"></label>
                    <label class="flex flex-col w-36"><span class="text-xs font-medium mb-1">Từ ngày</span>
                        <input name="starts_on" value="{{ old('starts_on') }}" required class="input input-bordered input-sm w-full fp-init"></label>
                    <label class="flex flex-col w-36"><span class="text-xs font-medium mb-1">Đến ngày</span>
                        <input name="ends_on" value="{{ old('ends_on') }}" required class="input input-bordered input-sm w-full fp-init"></label>
                </fieldset>
                <label class="flex flex-col w-44"><span class="text-xs font-medium mb-1">Hạn nộp (không bắt buộc)</span>
                    <input name="due_on" value="{{ old('due_on') }}" class="input input-bordered input-sm w-full fp-init"></label>
                <div class="flex gap-2 sm:ml-auto">
                    <button type="button" class="btn btn-ghost btn-sm" @click="adding = false">Hủy</button>
                    <button class="btn btn-primary btn-sm">Lập kỳ</button>
                </div>
            </div>
        </div>
    </form>
    @endcan
</div>

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách kỳ">
    <div class="flex flex-wrap items-end gap-3 p-4">
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-medium mb-1">Tên hoặc mã kỳ</span>
            <input type="search" id="period-search" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        <div class="flex flex-col w-full sm:w-36"><label for="period-year" class="text-xs font-medium mb-1">Năm</label>
            <select id="period-year" autocomplete="off" class="select select-bordered select-sm w-full ts-init">
                <option value="">Tất cả</option>
                @foreach ($rows->flatMap(fn ($row) => $row['years'])->unique()->sortDesc() as $year)<option value="{{ $year }}">{{ $year }}</option>@endforeach
            </select></div>
        <div class="flex flex-col w-full sm:w-52"><label for="period-status" class="text-xs font-medium mb-1">Trạng thái</label>
            <select id="period-status" autocomplete="off" class="select select-bordered select-sm w-full ts-init">
                <option value="">Tất cả ({{ $rows->count() }})</option>
                @foreach (\App\Enums\ReportingPeriodStatus::cases() as $status)<option value="{{ $status->value }}">{{ $status->label() }} ({{ $rows->where('status', $status->value)->count() }})</option>@endforeach
            </select></div>
    </div>
    <div class="tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-hidden"><div id="period-table" data-rows="{{ $rows->toJson(JSON_UNESCAPED_UNICODE) }}"></div></div>
</section>
@endsection

@push('styles')
    <x-tabulator-theme />
    @vite(['resources/scss/pages/reporting-periods.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tabulator.js', 'resources/js/pages/reporting-periods.js'], 'build/backend')
@endpush
