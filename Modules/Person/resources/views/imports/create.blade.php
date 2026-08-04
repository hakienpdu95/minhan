@extends('layouts.backend')
@section('title', 'Import Person')

@section('content')
<div class="max-w-lg">
    <a href="{{ route('backend.persons.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Person</a>
    <h1 class="text-2xl font-bold text-base-content mb-2">Import cơ cấu & người dùng</h1>
    <p class="text-sm text-base-content/50 mb-4">File Excel/CSV có cột: <code class="bg-base-200 px-1 rounded">legal_name</code>, <code class="bg-base-200 px-1 rounded">email</code>, <code class="bg-base-200 px-1 rounded">phone</code>, <code class="bg-base-200 px-1 rounded">department_code</code> (tùy chọn). Sau khi tải lên, hệ thống chỉ <strong>validate + preview</strong> — bạn xem trước rồi mới bấm "Commit".</p>

    <form method="POST" action="{{ route('backend.person-imports.store') }}" enctype="multipart/form-data" class="bg-base-100 border border-base-200 rounded-xl p-5 space-y-4">
        @csrf
        <div class="form-control">
            <label class="label label-text text-sm">File (.xlsx, .xls, .csv, tối đa 2MB) <span class="text-error">*</span></label>
            <input type="file" name="import_file" required accept=".xlsx,.xls,.csv" class="file-input file-input-bordered file-input-sm w-full @error('import_file') input-error @enderror">
            @error('import_file')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Tải lên & Validate</button>
    </form>
</div>
@endsection
