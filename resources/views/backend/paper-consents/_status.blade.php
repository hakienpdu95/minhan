@php($next = $consent->replacement())
<span class="badge badge-sm whitespace-nowrap {{ $consent->isActive() ? 'badge-success' : 'badge-ghost' }}">{{ $next ? 'Đã thay phiếu' : $consent->statusLabel() }}</span>
