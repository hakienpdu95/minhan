{{-- Kết luận của một năng lực. $item: phần tử items của TwinOverview. --}}
@if ($item->category)
<span class="badge badge-sm {{ $item->category->badgeClass() }} whitespace-nowrap" title="{{ $item->category->hint() }}">{{ $item->category->label() }}</span>
@else
<span class="text-xs text-base-content/70">{{ $item->nodeId ? 'Vị trí không bắt buộc' : 'Chưa có kết quả' }}</span>
@endif
