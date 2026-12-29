{{-- Tham số: progress (DevelopmentPlan::progress()). --}}
@if ($progress['total'] === 0)
<span class="text-xs text-base-content/70">Chưa có hoạt động</span>
@else
<progress class="progress progress-success w-full" value="{{ $progress['done'] }}" max="{{ $progress['total'] }}" aria-label="Tiến độ {{ $progress['percent'] }}%"></progress>
<p class="text-xs whitespace-nowrap">Xong {{ $progress['done'] }}/{{ $progress['total'] }} hoạt động ({{ $progress['percent'] }}%)</p>
@if ($progress['overdue'] > 0)
<p class="text-xs font-semibold">Quá hạn {{ $progress['overdue'] }}</p>
@endif
@endif
