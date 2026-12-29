{{-- Nút trả lời và hủy của đơn đặt hàng, đơn mượn. Tham số: request, may, route (tiền tố tên route). --}}
<div class="flex flex-wrap justify-end gap-1">
    @if ($may['respond'])
    <form method="POST" action="{{ route("{$route}.accept", $request) }}" onsubmit="return confirm('Nhận yêu cầu này?')">@csrf<button class="btn btn-success btn-xs">Nhận</button></form>
    <form method="POST" action="{{ route("{$route}.reject", $request) }}" onsubmit="return askNote(this, 'Lý do từ chối:', true)">@csrf<input type="hidden" name="note"><button class="btn btn-ghost btn-xs text-error">Từ chối</button></form>
    @elseif ($may['received'] && $request->status === \App\Enums\ExchangeStatus::Pending)
    <span class="text-xs text-base-content/60">Bạn gửi, cần người khác trả lời</span>
    @endif
    @if ($may['cancel'])
    @php($needsReason = $request->status === \App\Enums\ExchangeStatus::Accepted)
    <form method="POST" action="{{ route("{$route}.cancel", $request) }}" onsubmit="return {{ $needsReason ? "askNote(this, 'Lý do hủy:', true)" : "confirm('Hủy yêu cầu này?')" }}">@csrf @if ($needsReason)<input type="hidden" name="note">@endif<button class="btn btn-ghost btn-xs">Hủy</button></form>
    @endif
</div>

@once
@push('scripts')
<script>
    function askNote(form, question, required) {
        const note = window.prompt(question);
        if (note === null || (required && note.trim() === '')) return false;
        form.elements.note.value = note.trim().slice(0, 500);
        return true;
    }
</script>
@endpush
@endonce
