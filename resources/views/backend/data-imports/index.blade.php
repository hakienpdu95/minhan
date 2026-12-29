@extends('layouts.backend')
@section('title', 'Nạp từ file CSV')

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\ImportType;
    $link = fn (ImportType $item, string $action, ...$rest) => route("backend.data-imports.{$item->value}.{$action}", ...$rest);
    [$required, $guide] = [$type->required(), $type->guide()];
    $noTaxCode = $sources === null && $type !== ImportType::Labor && ! $taxCode;
@endphp
<h1 class="text-2xl font-bold text-base-content">Nạp từ file CSV</h1>
<p class="text-sm text-base-content/60 mt-0.5 mb-5">Tải file mẫu, điền số liệu, tải lên để xem trước. Chưa có gì được ghi cho đến khi bạn xác nhận.</p>

@if ($errors->any())
<div role="alert" class="alert alert-error py-3 px-4 mb-5 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<nav aria-label="Loại file" class="tabs tabs-border mb-4 flex-wrap">
    @foreach ($types as $item)<a href="{{ $link($item, 'index', $periodId ? ['period' => $periodId] : []) }}" @if ($item === $type) aria-current="page" @endif class="tab {{ $item === $type ? 'tab-active' : '' }}">{{ $item->label() }}</a>@endforeach
</nav>

<div class="card bg-base-100 shadow-sm border border-base-200 mb-5"><div class="card-body p-4 gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
        <p>
            @if ($type === ImportType::Labor)
                Chỉ nhận người đã có phiếu đồng ý còn hiệu lực{{ $wardLimited ? ' và hồ sơ thuộc xã bạn phụ trách' : '' }}.
            @elseif ($sources !== null) Nhận số liệu của mọi tổ chức, phân biệt bằng mã số thuế.
            @elseif ($noTaxCode) Tổ chức của bạn chưa có mã số thuế trong hệ thống nên chưa nạp được file.
            @else Cột <code>tax_code</code> ở mọi dòng phải là <b>{{ $taxCode }}</b> (mã số thuế của tổ chức bạn).
            @endif
            Mỗi file tối đa {{ number_format(\App\Services\Import\WebImport::MAX_ROWS, 0, ',', '.') }} dòng.
        </p>
        <a href="{{ $link($type, 'template') }}" class="btn btn-outline btn-sm">Tải file mẫu</a>
    </div>

    @if ($periods->isEmpty())
    <p class="alert py-2 px-4 text-sm">Không có kỳ nào đang ở trạng thái nháp nên chưa nạp được file.</p>
    @elseif (! $noTaxCode)
    <form method="POST" action="{{ $link($type, 'store') }}" enctype="multipart/form-data" class="grid gap-3 items-end md:grid-cols-6" onsubmit="this.querySelector('button').disabled = true">
        @csrf
        <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period_id" required class="select select-bordered select-sm w-full">
                @foreach ($periods as $period)<option value="{{ $period->id }}" @selected(old('period_id', $periodId) === $period->id)>{{ $period->code }} – {{ $period->name }}</option>@endforeach
            </select></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Ngày chốt số liệu</span>
            <input type="date" name="cutoff_date" value="{{ old('cutoff_date', now()->toDateString()) }}" required class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">File CSV</span>
            <input type="file" name="file" accept=".csv" required class="file-input file-input-bordered file-input-sm w-full"></label>
        <button class="btn btn-primary btn-sm">Xem trước</button>
        @if ($organizations)
        <label class="flex flex-col md:col-span-3"><span class="label-text text-xs font-medium mb-1">Tổ chức đã thu thập đồng ý</span>
            <select name="organization_id" required class="select select-bordered select-sm w-full"><option value="">Chọn tổ chức</option>
                @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
            </select></label>
        @endif
        @if ($sources)
        <label class="flex flex-col md:col-span-3"><span class="label-text text-xs font-medium mb-1">Nguồn số liệu</span>
            <select name="data_source_id" class="select select-bordered select-sm w-full">
                @foreach ($sources as $item)<option value="{{ $item->id }}" @selected(old('data_source_id') ? old('data_source_id') === $item->id : $item->code === $type->sourceCode())>{{ $item->name }}</option>@endforeach
            </select></label>
        @endif
    </form>
    @endif

    <details class="text-sm">
        <summary class="cursor-pointer font-medium">Cách điền từng cột</summary>
        <p class="my-2 text-base-content/70">Trong Excel, định dạng cột mã là "Văn bản" để không mất số 0 ở đầu, rồi lưu dạng "CSV UTF-8". Xóa các dòng ví dụ trong file mẫu. Khi nạp lại, ô trống ở cột không bắt buộc giữ nguyên số đang lưu.</p>
        <div class="overflow-x-auto"><table class="table table-xs">
            <thead><tr><th>Cột</th><th>Bắt buộc</th><th>Cách điền</th></tr></thead>
            <tbody>@foreach ($guide as $column => $text)<tr><td><code>{{ $column }}</code></td><td>{{ in_array($column, $required, true) ? 'Có' : '' }}</td><td>{{ $text }}</td></tr>@endforeach</tbody>
        </table></div>
    </details>
</div></div>

<h2 class="font-semibold mb-2">Lịch sử nạp: {{ mb_strtolower($type->label()) }}</h2>
<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Thời điểm</th><th>File</th><th>Kỳ</th><th>Người nạp</th><th class="text-right">Ghi mới</th><th class="text-right">Cập nhật</th><th class="text-right">Trùng</th><th class="text-right">Lỗi</th><th>Kết quả</th><th></th></tr></thead>
        <tbody>
            @forelse ($batches as $batch)
            <tr>
                <td class="whitespace-nowrap">{{ ($batch->finished_at ?? $batch->created_at)->format('d/m/Y H:i') }}</td>
                <td class="max-w-56 truncate" title="{{ $batch->file_name }}">{{ $batch->file_name }}@if ($sources && $batch->organization)<span class="block text-xs text-base-content/60">{{ $batch->organization->name }}</span>@endif</td>
                <td class="whitespace-nowrap">{{ $batch->period?->code ?? '–' }}</td>
                <td>{{ $batch->importer?->name ?? 'Dòng lệnh' }}</td>
                @foreach (['rows_created', 'rows_updated', 'rows_duplicate', 'rows_error'] as $count)<td class="text-right">{{ number_format($batch->{$count}, 0, ',', '.') }}</td>@endforeach
                <td>{{ $batch->status->label() }}</td>
                <td class="text-right"><a href="{{ $link($type, 'show', $batch) }}" class="btn btn-ghost btn-xs">Xem</a></td>
            </tr>
            @empty
            <tr><td colspan="10" class="text-center text-base-content/60 py-8">Chưa nạp file nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $batches->links() }}</div>
@endsection
