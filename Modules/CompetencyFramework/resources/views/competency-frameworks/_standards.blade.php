{{-- Danh sách Bộ chuẩn theo nhóm, dùng cho trang quản lý và trang tra cứu. $editable: có nút nhập nội dung và gỡ (cần hàm write() của Alpine). --}}
@php
    $editable ??= false;
@endphp
@if ($standards->isEmpty())
<p class="text-sm text-base-content/70 py-4">Không có Bộ chuẩn nào{{ array_filter(\Illuminate\Support\Arr::only($filters, ['group', 'q'])) ? ' khớp bộ lọc' : '' }}.</p>
@else
@include('competencyframework::competency-frameworks._scale')
@foreach ($standards->getCollection()->groupBy('group.name') as $group => $items)
<h3 class="font-semibold text-sm border-b border-base-300 pb-2 mt-5">{{ $group }} <span class="font-normal text-base-content/70">({{ $items->count() }})</span></h3>
<div class="divide-y divide-base-200">
    @foreach ($items as $standard)
    @include('competencyframework::competency-frameworks._standard')
    @endforeach
</div>
@endforeach
<div class="mt-4">{{ $standards->links() }}</div>
@endif
