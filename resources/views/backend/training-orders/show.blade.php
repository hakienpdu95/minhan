@extends('layouts.backend')
@php($course = $order->course_name ?? $order->offering->academicMajor->name)
@section('title', 'Đơn đào tạo nâng cao')
@section('crumb', $course)

@section('content')
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $course }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $order->organization->name }} đặt {{ $order->provider->name }}</p>
    </div>
    <div class="text-right">@include('backend.partials.exchange-status', ['request' => $order])
        <div class="mt-2">@include('backend.partials.exchange-actions', ['request' => $order, 'may' => $may, 'route' => 'backend.training-orders'])</div></div>
</div>

@foreach ($errors->all() as $error)<div class="alert alert-error py-3 px-4 mb-4 text-sm">{{ $error }}</div>@endforeach

<div class="grid gap-4 lg:grid-cols-3 mb-5">
    <section class="card bg-base-100 border border-base-200 p-5">
        <h2 class="font-semibold mb-3">Nội dung đơn</h2>
        <dl class="grid grid-cols-2 gap-2 text-sm">
            <dt class="text-base-content/70">Số người</dt><dd class="font-medium">{{ $order->quantity }}</dd>
            <dt class="text-base-content/70">Cần xong trước</dt><dd class="font-medium">{{ $order->needed_by->format('d/m/Y') }}@if ($order->isOverdue()) <span class="text-error">(quá hạn)</span>@endif</dd>
            @if ($order->sent_at)<dt class="text-base-content/70">Gửi lúc</dt><dd>{{ $order->sent_at->format('H:i d/m/Y') }}</dd>@endif
            @if ($order->completed_at)<dt class="text-base-content/70">Hoàn thành</dt><dd>{{ $order->completed_at->format('H:i d/m/Y') }}, đã đào tạo {{ $order->trained_quantity }} người</dd>@endif
            @if ($order->note)<dt class="text-base-content/70">Yêu cầu thêm</dt><dd class="wrap-anywhere">{{ $order->note }}</dd>@endif
            @if ($learners)<dt class="text-base-content/70">Căn cứ</dt><dd><a href="{{ route('backend.gap-summaries.show', $order->gap_summary_id) }}" class="link">Bản tổng hợp khoảng cách</a></dd>@endif
        </dl>
    </section>
    <section class="card bg-base-100 border border-base-200 p-5 lg:col-span-2 overflow-x-auto">
        <h2 class="font-semibold mb-1">Năng lực cần học</h2>
        <table class="table table-sm">
            <thead><tr><th>Năng lực</th><th>Cần học</th><th>Khóa dạy</th><th class="text-right">Số người</th></tr></thead>
            <tbody>@foreach ($order->lines as $line)
                <tr><td>{{ $line->competency_label }}</td><td class="whitespace-nowrap">{{ $line->rangeLabel() }}</td>
                    <td class="whitespace-nowrap">{{ $line->exit_level === null ? 'Ghi khi cơ sở nhận đơn' : ucfirst($line::levelLabel($line->entry_level)) . ' → ' . $line::levelLabel($line->exit_level) }}</td><td class="text-right tabular-nums">{{ $line->quantity }}</td></tr>
            @endforeach</tbody>
        </table>
    </section>
</div>

@if ($learners)
@if ($learners['mismatch'] !== null)
<div class="alert alert-warning py-3 px-4 mb-4 text-sm">Cơ sở khai đã đào tạo {{ $order->trained_quantity }} người, đơn vị bạn ghi {{ $learners['mismatch'] }} học viên hoàn thành. Hãy kiểm tra lại với cơ sở.</div>
@endif
<section class="card bg-base-100 border border-base-200 p-5 mb-5 overflow-x-auto">
    <h2 class="font-semibold">Học viên ({{ $learners['seated'] }}/{{ $order->quantity }})@if ($gone = $learners['rows']->count() - $learners['seated'])<span class="font-normal text-sm text-base-content/70">, {{ $gone }} đã thôi học</span>@endif</h2>
    <p class="text-xs text-base-content/70 mb-2">Chỉ đơn vị bạn thấy danh sách này. Ghi "Hoàn thành" không tự nâng cấp độ; cấp độ chỉ đổi sau khi đánh giá lại.</p>
    <table class="table table-sm">
        <thead><tr><th>Học viên</th><th>Năng lực theo học</th><th>Kết quả học</th><th></th></tr></thead>
        <tbody>
            @forelse ($learners['rows'] as $row)
            <tr>
                <td>{{ $row['name'] ?? 'Học viên đã rút đồng ý' }}</td>
                <td class="text-xs">@foreach ($row['lines'] as $line)<p>{{ $line->orderCompetency->competency_label }} (vào học: {{ \App\Models\TrainingOrderCompetency::levelLabel($line->level_at_enrolment) }})</p>@endforeach</td>
                <td>@if ($row['dropped'])<p>Thôi học {{ $row['dropped']->format('d/m/Y') }}</p>@if ($row['reason'])<p class="text-xs text-base-content/70 wrap-anywhere">{{ $row['reason'] }}</p>@endif
                    @elseif ($row['status'] === null)<span class="text-base-content/70">Không hiển thị</span>
                    @elseif ($learners['canGrade'])
                    <form method="POST" action="{{ route('backend.training-orders.participants.update', [$order, $row['id']]) }}">@csrf @method('PUT')
                        <select name="status" class="select select-bordered select-xs" aria-label="Kết quả học" onchange="this.form.submit()">@foreach ([\App\Enums\ParticipantStatus::Enrolled, \App\Enums\ParticipantStatus::Completed, \App\Enums\ParticipantStatus::NotPassed] as $case)<option value="{{ $case->value }}" @selected($row['status'] === $case)>{{ $case->label() }}</option>@endforeach</select></form>
                    @else{{ $row['status']->label() }}@endif</td>
                <td class="text-right whitespace-nowrap">
                    @if ($row['person_id'] && ! $row['dropped'] && auth()->user()->can('create', \Modules\Evidence\Models\Evidence::class))<a href="{{ route('backend.evidences.create', ['person_id' => $row['person_id']]) }}" class="btn btn-ghost btn-xs">Nộp chứng nhận</a>@endif
                    @if ($learners['canGrade'] && $row['status'] === \App\Enums\ParticipantStatus::Enrolled)<form method="POST" action="{{ route('backend.training-orders.participants.update', [$order, $row['id']]) }}" class="inline" onsubmit="return askNote(this, 'Lý do thôi học:', true)">@csrf @method('PUT')<input type="hidden" name="status" value="dropped_out"><input type="hidden" name="note"><button class="btn btn-ghost btn-xs text-error">Thôi học</button></form>@endif
                </td>
            </tr>
            @empty
            <tr><td colspan="4" class="text-center text-base-content/70 py-6">{{ $learners['running'] ? 'Chưa gắn học viên nào.' : 'Gắn học viên được sau khi cơ sở đào tạo nhận đơn.' }}</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($learners['canAdd'])
    <h3 class="font-medium mt-4 mb-2">Gắn học viên</h3>
    @forelse ($learners['candidates'] as $row)
    <form method="POST" action="{{ route('backend.training-orders.participants.store', $order) }}" class="flex flex-wrap items-center gap-3 py-2 border-t border-base-200 text-sm">
        @csrf
        <input type="hidden" name="person_id" value="{{ $row['person']->id }}">
        <span class="w-48">{{ $row['person']->full_name }}</span>
        <span class="flex flex-wrap gap-3 flex-1">@foreach ($row['lines'] as $line)<label class="flex items-center gap-1"><input type="checkbox" name="lines[]" value="{{ $line->id }}" checked class="checkbox checkbox-xs">{{ $line->competency_label }}</label>@endforeach</span>
        <button class="btn btn-outline btn-xs">Gắn</button>
    </form>
    @empty
    <p class="text-sm text-base-content/70">Không còn ai giữ vị trí này, đã đồng ý và đang ở khoảng cấp của đơn.</p>
    @endforelse
    @endif
</section>

@if ($learners['cycle'] || $order->status === \App\Enums\ExchangeStatus::Completed)
<section id="danh-gia-lai" class="card bg-base-100 border border-base-200 p-5 scroll-mt-20">
    <h2 class="font-semibold mb-1">Đánh giá lại</h2>
    @if ($learners['cycle'])
    <p class="text-sm">Đã lập <a href="{{ route('backend.appraisal-cycles.edit', $learners['cycle']) }}" class="link">{{ $learners['cycle']->name }}</a>.</p>
    @elseif ($learners['eligible'] === 0)
    <p class="text-sm">Chưa có học viên nào hoàn thành, còn đồng ý và còn giữ vị trí. Hãy ghi kết quả học trước.</p>
    @else
    <p class="text-sm mb-3">{{ $learners['eligible'] }} học viên được đánh giá lại. Phiếu chỉ gồm năng lực đã học, các năng lực khác giữ nguyên kết quả cũ. Lập đợt xong thì không sửa kết quả học nữa.</p>
    <form method="POST" action="{{ route('backend.training-orders.reassess', $order) }}" class="flex flex-wrap items-end gap-3">
        @csrf
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Phương pháp</span>
            <select name="method" class="select select-bordered select-sm">@foreach ([\Modules\Appraisal\Enums\AssessmentMethod::Manager, \Modules\Appraisal\Enums\AssessmentMethod::Expert] as $method)<option value="{{ $method->value }}">{{ $method->label() }}</option>@endforeach</select></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Người chấm</span>
            <select name="assessor_person_id" required class="select select-bordered select-sm"><option value="">Chọn người chấm</option>@foreach ($learners['assessors'] as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach</select></label>
        <button class="btn btn-primary btn-sm">Lập đợt đánh giá lại</button>
    </form>
    @endif
</section>
@endif
@endif
@endsection
