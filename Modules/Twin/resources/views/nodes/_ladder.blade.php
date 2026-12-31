{{-- Năm vạch ứng với L1–L5: đậm là đã có, vàng là còn thiếu để đạt mức vị trí cần. Chữ cạnh bên nói cùng nội dung. --}}
<span class="flex gap-0.5 mt-1" aria-hidden="true">
    @foreach (range(1, 5) as $step)<span class="h-1.5 flex-1 rounded-sm {{ $step <= ($level ?? 0) ? 'bg-primary' : ($target !== null && $step <= $target ? 'bg-warning' : 'bg-base-300') }}"></span>@endforeach
</span>
