{{-- Nút duyệt nội bộ, trả lời, ghi kết quả và hủy của đơn đặt hàng. Tham số: request, may, route (tiền tố tên route). --}}
@php
    use App\Enums\ExchangeStatus as S;
    $post = fn (string $action) => route("{$route}.{$action}", $request);
@endphp
<div class="flex flex-wrap justify-end gap-1">
    @if ($may['submit'])
    <form method="POST" action="{{ $post('submit') }}">@csrf<button class="btn btn-primary btn-xs">Gửi lại</button></form>
    @endif
    @if ($may['approve'])
    <form method="POST" action="{{ $post('approve') }}" onsubmit="return confirm('Duyệt và gửi đơn cho cơ sở đào tạo?')">@csrf<button class="btn btn-success btn-xs">Duyệt, gửi</button></form>
    <form method="POST" action="{{ $post('return') }}" onsubmit="return askNote(this, 'Lý do trả lại:', true)">@csrf<input type="hidden" name="note"><button class="btn btn-ghost btn-xs">Trả lại</button></form>
    @elseif ($request->status === S::PendingApproval && $request->sent_by === auth()->id())
    <span class="text-xs text-base-content/70">Bạn lập, cần người khác duyệt</span>
    @endif
    @if ($may['respond'])
    <form method="POST" action="{{ $post('accept') }}" onsubmit="return confirm('Nhận yêu cầu này?')">@csrf<button class="btn btn-success btn-xs">Nhận</button></form>
    <form method="POST" action="{{ $post('reject') }}" onsubmit="return askNote(this, 'Lý do từ chối:', true)">@csrf<input type="hidden" name="note"><button class="btn btn-ghost btn-xs text-error">Từ chối</button></form>
    @elseif ($may['received'] && $request->status === S::Sent)
    <span class="text-xs text-base-content/60">Bạn gửi, cần người khác trả lời</span>
    @endif
    @if ($may['start'])
    <form method="POST" action="{{ $post('start') }}">@csrf<button class="btn btn-outline btn-xs">Bắt đầu học</button></form>
    @endif
    @if ($may['complete'])
    <form method="POST" action="{{ $post('complete') }}" class="flex justify-end gap-1">@csrf
        <input type="number" name="trained_quantity" min="0" max="{{ $request->quantity }}" required aria-label="Số người đã đào tạo" placeholder="Đã dạy" class="input input-bordered input-xs w-20"><button class="btn btn-outline btn-xs">Hoàn thành</button></form>
    @endif
    @if ($may['cancel'])
    @php($needsReason = in_array($request->status, S::RUNNING, true))
    <form method="POST" action="{{ $post('cancel') }}" onsubmit="return {{ $needsReason ? "askNote(this, 'Lý do hủy:', true)" : "confirm('Hủy yêu cầu này?')" }}">@csrf @if ($needsReason)<input type="hidden" name="note">@endif<button class="btn btn-ghost btn-xs">Hủy</button></form>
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
