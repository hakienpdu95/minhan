{{-- Lịch sử một dòng khai theo kỳ. Nhận $record, $history, $did (tên việc tạo), $describe(log, việc, log trước): list<string>. --}}
<section class="card bg-base-100 border border-base-200 p-5">
    <h2 class="font-semibold mb-3">Lịch sử</h2>
    @if ($history->isEmpty())<p class="text-sm text-base-content/70">Tạo lúc {{ $record->created_at->format('H:i d/m/Y') }}, chưa có thay đổi nào sau đó.</p>
    @else
    <ul class="text-sm divide-y divide-base-200">
        @foreach ($history as $log)
        @php
            $action = Str::afterLast($log->action, '.');
            $parts  = $describe($log, $action, $loop->first ? null : $history[$loop->index - 1]);
        @endphp
        <li class="py-2"><span class="font-medium">{{ ['created' => $did, 'updated' => 'Sửa', 'confirmed' => 'Xác nhận', 'cancelled' => 'Hủy', 'reopened' => $reopened ?? 'Đưa về dự kiến'][$action] ?? $action }}</span>{{ $parts ? ': ' . implode(', ', $parts) : '' }}
            <p class="text-xs text-base-content/70">{{ $log->created_at->format('H:i d/m/Y') }}{{ $log->causer ? ', ' . $log->causer->name : '' }}</p></li>
        @endforeach
    </ul>
    @endif
</section>
