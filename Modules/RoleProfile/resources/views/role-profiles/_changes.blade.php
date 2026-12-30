{{-- $changes: kết quả ProfileChanges, null khi không có bản nguồn. Đoạn dài chỉ nêu những dòng khác nhau. --}}
@php
    $kinds = ['added' => ['Thêm', 'badge-success'], 'changed' => ['Sửa', 'badge-info'], 'removed' => ['Bỏ', 'badge-error']];
    // [dòng chỉ có ở bản trước, dòng chỉ có ở bản này]; chỉ đổi thứ tự dòng thì nêu cả hai đoạn.
    $lines = function (string $old, string $new) {
        [$a, $b] = [explode("\n", $old), explode("\n", $new)];
        $found   = [implode("\n", array_diff($a, $b)), implode("\n", array_diff($b, $a))];
        return $found === ['', ''] ? [$old, $new] : $found;
    };
@endphp
<section class="mb-6" aria-labelledby="changes-title">
    @if ($changes === null)
    <h3 id="changes-title" class="font-semibold mb-1">Thay đổi so với bản trước</h3>
    <p class="text-sm text-base-content/70">{{ $roleProfile->change_reason ? 'Không còn bản trước để so sánh.' : 'Phiên bản khởi tạo, chưa có bản trước để so sánh.' }}</p>
    @else
    <h3 id="changes-title" class="font-semibold mb-1">Thay đổi so với bản trước ({{ $roleProfile->source->version }})</h3>
    @unless ($roleProfile->source->published_snapshot)<p class="text-sm text-base-content/70">{{ $roleProfile->source->version }} chưa lưu nội dung lúc ban hành, nên tên gọi của bản đó lấy theo danh mục hiện tại.</p>@endunless
    @if (! $changes)<p class="text-sm text-base-content/70">Chưa có thay đổi nào.</p>@endif
    @foreach ($changes as $section => $items)
    <h4 class="text-sm text-base-content/70 border-b border-base-300 pb-1 mt-4">{{ $section }} ({{ count($items) }})</h4>
    <ul class="divide-y divide-base-200 text-sm">
        @foreach ($items as $item)
        <li class="flex items-start gap-3 py-2">
            <span class="badge badge-sm badge-soft w-12 shrink-0 {{ $kinds[$item['kind']][1] }}">{{ $kinds[$item['kind']][0] }}</span>
            <div class="min-w-0 flex-1 break-words">
                <span class="font-medium">{{ $item['name'] }}</span>
                @foreach ($item['fields'] as $field)
                @php
                    [$old, $new] = [$field['old'], $field['new']];
                    $label = $field['label'] === $item['name'] ? '' : "{$field['label']}: ";
                    $long  = mb_strlen($old) + mb_strlen($new) > 160 || str_contains($old . $new, "\n");
                @endphp
                @if ($item['kind'] !== 'changed' && ! $long)
                <p class="text-base-content/70">{{ $label }}{{ $new !== '' ? $new : $old }}</p>
                @elseif (! $long)
                <p class="text-base-content/70">{{ $label }}<del>{{ $old !== '' ? $old : 'trống' }}</del> → <ins class="no-underline text-base-content">{{ $new !== '' ? $new : 'trống' }}</ins></p>
                @else
                <details>
                    <summary class="cursor-pointer text-base-content/70">{{ $label ?: 'Xem nội dung' }}{{ $label ? 'xem nội dung' : '' }}</summary>
                    <div class="grid gap-3 sm:grid-cols-2 mt-2">
                        @php [$gone, $come] = $lines($old, $new); @endphp
                        @if ($gone !== '')<div class="min-w-0"><p class="text-xs text-base-content/70">{{ $come === '' ? 'Bỏ đoạn' : 'Trước' }}</p><p class="whitespace-pre-line">{{ $gone }}</p></div>@endif
                        @if ($come !== '')<div class="min-w-0"><p class="text-xs text-base-content/70">{{ $gone === '' ? 'Thêm đoạn' : 'Sau' }}</p><p class="whitespace-pre-line">{{ $come }}</p></div>@endif
                    </div>
                </details>
                @endif
                @endforeach
            </div>
        </li>
        @endforeach
    </ul>
    @endforeach
    @endif
</section>
