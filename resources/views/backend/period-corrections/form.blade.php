@extends('layouts.backend')
@section('title', $correction ? 'Sửa đính chính' : 'Lập đính chính')

@section('crumb', $correction ? "Sửa lần {$correction->number}" : 'Lập đính chính')

@section('content')
@include('backend.partials.data-process')
<div class="mb-5 max-w-3xl">
    <h1 class="text-2xl font-bold">{{ $correction ? "Sửa đính chính lần {$correction->number}" : 'Lập đính chính' }}, {{ $period->name }}</h1>
    <p class="text-sm text-base-content/70 mt-1">Sửa một ô chi tiết thì thường phải sửa cả ô tổng. Ví dụ bớt một người đang làm việc thì cũng bớt ở tổng số hồ sơ, giới tính, trình độ và xã của người đó.</p>
</div>
@if ($errors->any())
<div role="alert" class="alert alert-error py-2 px-4 mb-5 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif
@if ($cells->isEmpty())
<p class="card bg-base-100 border border-base-200 p-6 text-sm">Kỳ này không có con số nào đã công bố để đính chính.</p>
@else
<form method="POST" action="{{ $correction ? route('backend.period-corrections.update', $correction) : route('backend.period-corrections.store') }}" class="card bg-base-100 border border-base-200 p-5 grid gap-5"
      x-data="{ cells: @js($cells->pluck('original', 'cell')), rows: @js($rows), show(n) { return n === undefined || n === null || n === '' ? '–' : Number(n).toLocaleString('vi-VN') },
                diff(row) { const from = this.cells[row.cell]; if (from === undefined || row.value === '' || row.value === null) return '–'; const d = Number(row.value) - from; return (d > 0 ? '+' : '') + d.toLocaleString('vi-VN') } }">
    @csrf
    @if ($correction)@method('PUT')@else<input type="hidden" name="period_id" value="{{ $period->id }}">@endif
    <div class="grid gap-4 md:grid-cols-[2fr_1fr]">
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Lý do đính chính</span>
            <textarea name="reason" rows="2" required minlength="10" maxlength="1000" class="textarea textarea-bordered textarea-sm w-full">{{ old('reason', $correction?->reason) }}</textarea></label>
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Số văn bản (nếu có)</span>
            <input name="reference" maxlength="255" value="{{ old('reference', $correction?->reference) }}" class="input input-bordered input-sm w-full"></label>
    </div>
    <div class="overflow-x-auto"><table class="table table-sm">
        <thead><tr><th class="min-w-72">Con số</th><th class="text-right">Số gốc</th><th>Số sau đính chính</th><th class="text-right">Chênh lệch</th><th class="min-w-48">Căn cứ</th><th></th></tr></thead>
        <tbody>
            <template x-for="(row, i) in rows" :key="i">
                <tr>
                    <td><select :name="`items[${i}][cell]`" x-model="row.cell" required aria-label="Con số" class="select select-bordered select-sm w-full">
                        <option value="">Chọn con số</option>
                        @foreach ($cells as $cell)<option value="{{ $cell['cell'] }}">{{ $cell['label'] }}</option>@endforeach
                    </select></td>
                    <td class="text-right" x-text="show(cells[row.cell])"></td>
                    <td><input type="number" min="0" required :name="`items[${i}][value]`" x-model="row.value" aria-label="Số sau đính chính" class="input input-bordered input-sm w-32"></td>
                    <td class="text-right" x-text="diff(row)"></td>
                    <td><input required maxlength="255" :name="`items[${i}][evidence]`" x-model="row.evidence" aria-label="Căn cứ" placeholder="Biên bản, công văn" class="input input-bordered input-sm w-full"></td>
                    <td><button type="button" class="btn btn-ghost btn-xs" x-show="rows.length > 1" @click="rows.splice(i, 1)">Bỏ</button></td>
                </tr>
            </template>
        </tbody>
    </table></div>
    <button type="button" class="btn btn-outline btn-sm justify-self-start" @click="rows.push({ cell: '', value: '', evidence: '' })">Thêm con số</button>
    @if ($merges)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="merges" value="1" checked class="checkbox checkbox-sm"> Bản này xử lý {{ $merges }} lần gộp hồ sơ đang chờ đính chính</label>@endif
    <div class="flex justify-end gap-2">
        <a href="{{ $correction ? route('backend.period-corrections.show', $correction) : route('backend.period-corrections.index', ['period' => $period->id]) }}" class="btn btn-ghost btn-sm">Hủy</a>
        <button class="btn btn-primary btn-sm">Lưu</button>
    </div>
</form>
@endif
@endsection
