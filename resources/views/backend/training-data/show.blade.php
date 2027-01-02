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
    $facts   = $offerings
        ? array_filter([$record->enrollment_quota !== null ? "chỉ tiêu {$number($record->enrollment_quota)} người" : null, $record->graduates !== null ? "{$number($record->graduates)} người tốt nghiệp trong kỳ" : null])
        : array_filter(["có {$number($record->quantity)} chiếc", $record->usable_quantity !== null ? "{$number($record->usable_quantity)} chiếc còn sử dụng được" : null]);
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
        <p class="mt-1">{{ $record->organization->name }}{{ $offerings ? ' dạy trình độ ' . mb_strtolower($major->levelLabel()) : '' }}{{ $facts ? ($offerings ? ', ' : ' ') . implode(', ', $facts) : '' }}.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('backend.training-data.index', ['type' => $type, 'period' => $record->period_id]) }}" class="btn btn-ghost btn-sm">Về danh sách</a>
        @if ($may['edit'])
        <form method="POST" action="{{ route('backend.training-data.destroy', [$type, $record]) }}" onsubmit="return confirm('Xóa dòng này khỏi kỳ?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error">Xóa</button></form>
        <a href="{{ route('backend.training-data.edit', [$type, $record]) }}" class="btn btn-outline btn-sm">Sửa</a>
        @endif
        @if ($may['reopen'])<form method="POST" action="{{ route('backend.training-data.reopen', [$type, $record]) }}">@csrf<button class="btn btn-outline btn-sm">Mở lại để sửa</button></form>@endif
        @if ($next)<a href="{{ route('backend.training-data.show', [$type, $next]) }}" class="btn btn-outline btn-sm">Xem dòng chờ tiếp theo</a>@endif
        @if ($may['confirm'])<form method="POST" action="{{ route('backend.training-data.confirm', $type) }}">@csrf<input type="hidden" name="ids[]" value="{{ $record->id }}"><button class="btn btn-success btn-sm">Xác nhận</button></form>@endif
    </div>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@if ($missing || $stale || $ownEntry)
<div class="card bg-base-100 border border-base-200 px-5 py-3 mb-4 text-sm grid gap-1">
    @if ($missing)<p><b>Chưa có:</b> {{ implode(', ', $missing) }}.{{ $offerings && ! $record->job_category_id ? ' Chưa gắn nghề thì ngành này không so được với nhu cầu tuyển dụng và không nhận được đơn đặt hàng.' : '' }}</p>@endif
    @if ($stale)<p><b>Ngành {{ $major->code }}</b> không còn trong danh mục đang hiệu lực.</p>@endif
    @if ($ownEntry)<p>Bạn nhập số liệu này nên cần người khác xác nhận.</p>@endif
</div>
@endif

<div class="grid gap-4 grid-cols-[minmax(0,1fr)] lg:grid-cols-2 items-start">
    <div class="grid gap-4">
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">{{ $offerings ? 'Ngành đang dạy' : 'Thiết bị' }}</h2>
            <dl class="{{ $dl }}">
                <dt class="text-base-content/70">Cơ sở đào tạo</dt><dd class="font-medium">{{ $record->organization->name }}</dd>
                @if ($offerings)
                <dt class="text-base-content/70">Ngành</dt><dd class="font-medium">{{ $major->code }} – {{ $major->name }}</dd>
                <dt class="text-base-content/70">Trình độ</dt><dd class="font-medium">{{ $major->levelLabel() }}</dd>
                <dt class="text-base-content/70">Nghề ra làm</dt><dd class="font-medium">@if ($record->jobCategory){{ $record->jobCategory->code }} – {{ $record->jobCategory->name }}@else<span class="font-normal text-base-content/70">Chưa gắn nghề</span>@endif</dd>
                @else
                <dt class="text-base-content/70">Tên thiết bị</dt><dd class="font-medium wrap-anywhere">{{ $record->name }}</dd>
                <dt class="text-base-content/70">Ngành sử dụng</dt><dd class="font-medium">{{ $major?->optionLabel() ?? 'Nhiều ngành dùng chung' }}</dd>
                @endif
                @foreach ($counts as $field => $label)
                <dt class="text-base-content/70">{{ $label }}</dt>
                <dd><span class="font-medium">{{ $record->{$field} === null ? $none : $number($record->{$field}) }}</span>
                    @if ($previous && $previous->{$field} !== null)
                    @php($change = $record->{$field} === null ? null : $record->{$field} - $previous->{$field})
                    <p class="text-xs text-primary mt-0.5"><a href="{{ route('backend.training-data.show', [$type, $previous]) }}" class="link">{{ $previous->period->name }}</a>: {{ $number($previous->{$field}) }}{{ $change === null ? '' : ($change ? ($change > 0 ? ', tăng ' : ', giảm ') . $number(abs($change)) : ', không đổi') }}</p>
                    @endif</dd>
                @endforeach
                @if (! $offerings && $record->usable_quantity !== null)<dt class="text-base-content/70">Không dùng được</dt><dd class="font-medium">{{ $number($record->quantity - $record->usable_quantity) }}</dd>@endif
            </dl>
        </section>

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

    <div class="grid gap-4">
        @include('backend.partials.record-source')

        @if ($taught !== null && ($taught->isNotEmpty() || $standards !== null))
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-1">Năng lực đầu ra</h2>
            <p class="text-xs text-base-content/70 mb-3">Khóa nhận người từ cấp nào và dạy tới cấp nào. Đơn vị đặt đào tạo nâng cao dựa vào bảng này để chọn khóa.</p>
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
            <form method="POST" action="{{ route('backend.training-data.competencies.store', $record) }}" class="grid gap-2 mt-3 sm:grid-cols-2">
                @csrf
                <label class="flex flex-col min-w-0 sm:col-span-2"><span class="label-text text-xs font-medium mb-1">Năng lực</span>
                    <select name="standard" required class="select select-bordered select-sm w-full"><option value="">Chọn năng lực</option>
                        @foreach ($standards as $framework)<optgroup label="{{ $framework->code }} {{ $framework->version }}">@foreach ($framework->taught as $competency)<option value="{{ $framework->id }}:{{ $competency->id }}" @selected(old('standard') === "{$framework->id}:{$competency->id}")>{{ $competency->code }} – {{ $competency->name }}</option>@endforeach</optgroup>@endforeach
                    </select></label>
                <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Nhận người từ cấp</span>
                    <select name="entry_level" class="select select-bordered select-sm">@foreach (range(0, 4) as $level)<option value="{{ $level }}" @selected((int) old('entry_level', 0) === $level)>{{ $scale::text($level) }}</option>@endforeach</select></label>
                <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Dạy tới cấp</span>
                    <select name="exit_level" class="select select-bordered select-sm">@foreach (range(1, 5) as $level)<option value="{{ $level }}" @selected((int) old('exit_level', 3) === $level)>{{ $scale::text($level) }}</option>@endforeach</select></label>
                <div class="sm:col-span-2 text-right"><button class="btn btn-outline btn-sm">Thêm năng lực</button></div>
            </form>
            @endif
            @endif
        </section>
        @endif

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

        @include('backend.partials.record-history', ['did' => $offerings ? 'Thêm ngành' : 'Thêm thiết bị', 'reopened' => 'Mở lại để sửa', 'describe' => $describe])
    </div>
</div>
@endsection
