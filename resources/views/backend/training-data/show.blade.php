@extends('layouts.backend')
@php
    $scale = \Modules\CompetencyFramework\Enums\ProficiencyScale::class;
    $offerings = $type === 'offerings';
    $name      = $offerings ? $record->academicMajor->name : $record->name;
@endphp
@section('title', ($offerings ? 'Ngành đang dạy: ' : 'Thiết bị thực hành: ') . $name)

@section('crumb', $name)

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\TrainingDataStatus as Status;
    $number  = fn ($n) => number_format((int) $n, 0, ',', '.');
    $missing = $record->missing();
    $major   = $record->academicMajor;
    $stale   = $major && (! $major->is_active || (int) $major->major_level !== \App\Models\AcademicMajor::ASSIGNABLE_LEVEL);
    $none    = new \Illuminate\Support\HtmlString('<span class="font-normal text-base-content/70">Chưa có số liệu</span>');
    $dl      = 'grid grid-cols-[8.5rem_minmax(0,1fr)] sm:grid-cols-[11rem_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-sm';
    $counts  = $offerings ? ['enrollment_quota' => 'Chỉ tiêu tuyển sinh', 'graduates' => 'Số tốt nghiệp'] : ['quantity' => 'Số lượng hiện có', 'usable_quantity' => 'Còn sử dụng được'];
    $texts   = ['name' => 'tên thiết bị', 'academic_major_id' => 'ngành sử dụng', 'job_category_id' => 'nghề ra làm'];
    $compare = fn (string $field) => $previous === null || $previous->{$field} === null ? null : ": {$number($previous->{$field})}"
        . ($record->{$field} === null ? '' : match ($record->{$field} <=> $previous->{$field}) { 1 => ', tăng ', -1 => ', giảm ', 0 => ', không đổi' } . ($record->{$field} === $previous->{$field} ? '' : $number(abs($record->{$field} - $previous->{$field}))));
    // Sửa ngay trên trang; thiết bị còn đổi được tên và ngành nên sửa ở trang riêng.
    $inline  = $offerings && $may['edit'];
    $describe = function ($log, string $action, $before) use ($counts, $texts, $number) {
        $context = $log->context_map;
        $old     = $before?->context_map;
        $show    = fn (?array $from, string $field) => isset($from[$field]) ? $number($from[$field]) : 'trống';
        $fields  = $action === 'updated' ? explode(',', (string) ($context['fields'] ?? '')) : [];
        $parts   = $action === 'created'
            ? array_map(fn ($field) => mb_strtolower($counts[$field]) . ' ' . $show($context, $field), array_filter(array_keys($counts), fn ($field) => isset($context[$field])))
            : array_map(fn ($field) => mb_strtolower($counts[$field]) . ($old ? ' từ ' . $show($old, $field) : '') . ' thành ' . $show($context, $field), array_intersect(array_keys($counts), $fields));

        return [...$parts, ...array_values(array_intersect_key($texts, array_flip($fields)))];
    };
@endphp
<div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 mb-4">
    <div class="flex-1 basis-80 max-w-3xl">
        <h1 class="text-2xl font-bold flex flex-wrap items-center gap-2">{{ $name }} <span class="badge badge-sm {{ $record->status->badgeClass() }}">{{ $record->status->label() }}</span></h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ implode(' · ', array_filter([$offerings ? "Mã ngành {$major->code}" : null, $offerings ? $major->levelLabel() : null, $record->organization->name])) }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('backend.training-data.index', ['type' => $type, 'period' => $record->period_id]) }}" class="btn btn-ghost btn-sm">Về danh sách</a>
        @if ($may['edit'])
        <form method="POST" action="{{ route('backend.training-data.destroy', [$type, $record]) }}" onsubmit="return confirm('Xóa dòng này khỏi kỳ?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error">Xóa</button></form>
        @unless ($inline)<a href="{{ route('backend.training-data.edit', [$type, $record]) }}" class="btn btn-outline btn-sm">Sửa</a>@endunless
        @endif
        @if ($may['reopen'])<form method="POST" action="{{ route('backend.training-data.reopen', [$type, $record]) }}">@csrf<button class="btn btn-outline btn-sm">Mở lại để sửa</button></form>@endif
        @if ($next)<a href="{{ route('backend.training-data.show', [$type, $next]) }}" class="btn btn-outline btn-sm">Xem dòng chờ tiếp theo</a>@endif
        @if ($may['confirm'])<form method="POST" action="{{ route('backend.training-data.confirm', $type) }}">@csrf<input type="hidden" name="ids[]" value="{{ $record->id }}"><button class="btn btn-success btn-sm">Xác nhận</button></form>@endif
    </div>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@if (($missing && ! $inline) || $stale || $ownEntry)
<div class="card bg-base-100 border border-base-200 px-5 py-3 mb-4 text-sm grid gap-1">
    @if ($missing && ! $inline)<p><b>Chưa có:</b> {{ implode(', ', $missing) }}.{{ $offerings && ! $record->job_category_id ? ' Chưa gắn nghề thì không so được với nhu cầu tuyển dụng và không nhận được đơn đặt hàng.' : '' }}</p>@endif
    @if ($stale)<p><b>Ngành {{ $major->code }}</b> không còn trong danh mục đang hiệu lực.</p>@endif
    @if ($ownEntry)<p>Bạn nhập số liệu này nên cần người khác xác nhận.</p>@endif
</div>
@endif

<div class="grid gap-4 grid-cols-[minmax(0,1fr)] lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] items-start">
    <div class="grid gap-4 grid-cols-[minmax(0,1fr)]">
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Số liệu trong kỳ</h2>
            @if ($inline)
            <form id="training-form" method="POST" action="{{ route('backend.training-data.update', [$type, $record]) }}" autocomplete="off" class="grid gap-4 sm:grid-cols-2">
                @csrf @method('PUT')
                <div class="flex flex-col min-w-0 sm:col-span-2"><label for="job_category_id" class="text-xs font-medium mb-1">Nghề người học ra làm</label>
                    <select id="job_category_id" name="job_category_id" class="select select-bordered select-sm w-full ts-init"><option value="">Gõ mã hoặc tên nghề</option>
                        @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id', $record->job_category_id) === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
                    </select>
                    @unless ($record->job_category_id)<span class="text-xs mt-1">Chưa gắn nghề thì không so được với nhu cầu tuyển dụng và không nhận được đơn đặt hàng.</span>@endunless</div>
                @foreach ($counts as $field => $label)
                <label class="flex flex-col"><span class="text-xs font-medium mb-1">{{ $label }}</span>
                    <input type="number" name="{{ $field }}" value="{{ old($field, $record->{$field}) }}" min="0" max="999999" placeholder="Chưa có thì để trống" @class(['input input-bordered input-sm w-full', 'input-error' => $errors->has($field)])>
                    @if ($was = $compare($field))<span class="text-xs text-base-content/70 mt-1">{{ $previous->period->name }}{{ $was }}</span>@endif</label>
                @endforeach
                <div class="sm:col-span-2 text-right"><button class="btn btn-primary btn-sm">Lưu số liệu</button></div>
            </form>
            @else
            <dl class="{{ $dl }}">
                @if ($offerings)
                <dt class="text-base-content/70">Nghề ra làm</dt><dd class="font-medium">@if ($record->jobCategory){{ $record->jobCategory->code }} – {{ $record->jobCategory->name }}@else<span class="font-normal text-base-content/70">Chưa gắn nghề</span>@endif</dd>
                @else
                <dt class="text-base-content/70">Ngành sử dụng</dt><dd class="font-medium">{{ $major?->optionLabel() ?? 'Nhiều ngành dùng chung' }}</dd>
                @endif
                @foreach ($counts as $field => $label)
                <dt class="text-base-content/70">{{ $label }}</dt>
                <dd><span class="font-medium">{{ $record->{$field} === null ? $none : $number($record->{$field}) }}</span>
                    @if ($was = $compare($field))<p class="text-xs text-base-content/70 mt-0.5"><a href="{{ route('backend.training-data.show', [$type, $previous]) }}" class="link">{{ $previous->period->name }}</a>{{ $was }}</p>@endif</dd>
                @endforeach
                @if (! $offerings && $record->usable_quantity !== null)<dt class="text-base-content/70">Không dùng được</dt><dd class="font-medium">{{ $number($record->quantity - $record->usable_quantity) }}</dd>@endif
            </dl>
            @endif
        </section>

        @if ($taught !== null && ($taught->isNotEmpty() || $standards !== null))
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold">Năng lực đầu ra</h2>
            <p class="text-xs text-base-content/70 mb-3">Để đơn vị đặt đào tạo nâng cao chọn khóa.</p>
            @if ($taught->isEmpty())<p class="text-sm text-base-content/70">Chưa khai năng lực nào.</p>
            @else
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($taught as $row)
                <li class="flex items-center justify-between gap-3 py-2">
                    <span>{{ $row->competency->code }} – {{ $row->competency->name }}<span class="block text-xs text-base-content/70">Khung {{ $row->framework->code }} {{ $row->framework->version }}</span></span>
                    <span class="flex items-center gap-2 shrink-0">{{ $scale::text($row->entry_level) }} → {{ $scale::text($row->exit_level) }}
                        @if ($standards !== null)<form method="POST" action="{{ route('backend.training-data.competencies.destroy', [$record, $row]) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs text-error">Xóa</button></form>@endif</span>
                </li>
                @endforeach
            </ul>
            @endif
            @if ($standards !== null)
            @if ($standards->isEmpty())<p class="text-sm mt-3">Chưa có khung năng lực nào đang hiệu lực để khai.</p>
            @else
            <form method="POST" action="{{ route('backend.training-data.competencies.store', $record) }}" autocomplete="off" class="grid gap-3 mt-3 items-end sm:grid-cols-[1fr_1fr_auto]">
                @csrf
                <div class="flex flex-col min-w-0 sm:col-span-3"><label for="standard" class="text-xs font-medium mb-1">Năng lực</label>
                    <select id="standard" name="standard" required class="select select-bordered select-sm w-full ts-init"><option value="">Gõ mã hoặc tên năng lực</option>
                        @foreach ($standards as $framework)<optgroup label="{{ $framework->code }} {{ $framework->version }}">@foreach ($framework->taught as $competency)<option value="{{ $framework->id }}:{{ $competency->id }}" @selected(old('standard') === "{$framework->id}:{$competency->id}")>{{ $competency->code }} – {{ $competency->name }}</option>@endforeach</optgroup>@endforeach
                    </select></div>
                @foreach (['entry_level' => ['Nhận người từ cấp', range(0, 4), 0], 'exit_level' => ['Dạy tới cấp', range(1, 5), 3]] as $field => [$label, $levels, $default])
                <div class="flex flex-col min-w-0"><label for="{{ $field }}" class="text-xs font-medium mb-1">{{ $label }}</label>
                    <select id="{{ $field }}" name="{{ $field }}" class="select select-bordered select-sm w-full ts-init">@foreach ($levels as $level)<option value="{{ $level }}" @selected((int) old($field, $default) === $level)>{{ $scale::text($level) }}</option>@endforeach</select></div>
                @endforeach
                <button class="btn btn-outline btn-sm">Thêm năng lực</button>
            </form>
            @endif
            @endif
        </section>
        @endif

        @if ($related !== null)
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">{{ $offerings ? 'Thiết bị thực hành của ngành' : 'Ngành đang dạy dùng thiết bị này' }}</h2>
            @if ($related->isEmpty())<p class="text-sm text-base-content/70">{{ $offerings ? 'Cơ sở chưa khai thiết bị nào cho ngành này trong kỳ.' : 'Cơ sở chưa khai đang dạy ngành này trong kỳ.' }}</p>
            @else
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($related as $item)
                <li class="flex items-baseline justify-between gap-3 py-2">
                    @if ($offerings)<span><a href="{{ route('backend.training-data.show', ['equipment', $item]) }}" class="link">{{ $item->name }}</a>@if (! $item->academic_major_id) <span class="text-xs text-base-content/70">dùng chung</span>@endif</span>
                    <span class="shrink-0">{{ $item->usable_quantity === null ? $number($item->quantity) . ', chưa kiểm kê' : "{$number($item->usable_quantity)}/{$number($item->quantity)} dùng được" }}</span>
                    @else<a href="{{ route('backend.training-data.show', ['offerings', $item]) }}" class="link">{{ $item->academicMajor->optionLabel() }}</a>
                    <span class="shrink-0">{{ $item->enrollment_quota === null ? 'Chưa có chỉ tiêu' : 'Chỉ tiêu ' . $number($item->enrollment_quota) }}</span>@endif
                </li>
                @endforeach
            </ul>
            @endif
        </section>
        @endif
    </div>

    <div class="grid gap-4 grid-cols-[minmax(0,1fr)]">
        @if ($orders !== null)
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Đơn đặt hàng đào tạo</h2>
            @if ($orders->isEmpty())<p class="text-sm text-base-content/70">{{ $record->status === Status::Confirmed ? 'Chưa có doanh nghiệp nào đặt hàng ngành này.' : 'Ngành được xác nhận rồi mới nhận được đơn đặt hàng.' }}</p>
            @else
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($orders as $order)<li class="flex items-center justify-between gap-3 py-2"><span>{{ $order->organization->name }}, {{ $number($order->quantity) }} người{{ $order->trained_quantity !== null ? ', đã đào tạo ' . $number($order->trained_quantity) : '' }}</span><span class="badge badge-sm whitespace-nowrap {{ $order->status->badgeClass() }}">{{ $order->status->label() }}</span></li>@endforeach
            </ul>
            <p class="text-sm mt-3"><a href="{{ route('backend.training-orders.index', ['period' => $record->period_id]) }}" class="link">Mở trang đặt hàng đào tạo</a></p>
            @endif
        </section>
        @endif

        @include('backend.partials.record-source')
        @include('backend.partials.record-history', ['did' => $offerings ? 'Thêm ngành' : 'Thêm thiết bị', 'reopened' => 'Mở lại để sửa', 'describe' => $describe])
    </div>
</div>
@endsection
