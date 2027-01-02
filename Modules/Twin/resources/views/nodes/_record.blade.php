{{-- Phần tra cứu của một bản kết quả. Cần $node, $snapshot, $withBasis, $canVerifyHash. --}}
<details class="mt-1">
    <summary class="cursor-pointer text-xs text-base-content/70 w-fit">Chi tiết kết quả lần {{ $snapshot->version_number }}</summary>
    @if ($withBasis)@include('twin::nodes._basis')@endif
    <p class="text-xs text-base-content/70 mt-2">Điểm {{ $snapshot->numeric_score ?? 'chưa có' }} · Quy tắc chấm {{ $snapshot->scoringRuleVersion->version_number ?? 'không rõ' }} · Mã chống sửa <code>{{ substr($snapshot->snapshot_hash, 0, 16) }}…</code>
        @if ($canVerifyHash)
        <button type="button" class="btn btn-ghost btn-xs verify-hash" data-url="{{ route('backend.twin.nodes.verify-hash', [$node, $snapshot]) }}">Kiểm tra bản ghi có bị sửa không</button>
        <span role="status"></span>
        @endif
    </p>
</details>
