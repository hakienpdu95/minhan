{{-- Giải thích các ký hiệu dùng ở mọi trang Bản sao số. --}}
<details class="mb-4 text-sm">
    <summary class="cursor-pointer text-base-content/80 w-fit">Cách đọc kết quả</summary>
    <div class="mt-2 grid gap-4 md:grid-cols-3 bg-base-100 border border-base-200 rounded-box p-4">
        <div>
            <p class="font-medium mb-1">Cấp năng lực</p>
            <p class="text-base-content/80">L1 là thấp nhất, L5 là cao nhất. "Chưa đạt L1" là đã chấm nhưng dưới cấp thấp nhất, khác với "Chưa đủ dữ liệu" là chưa chấm được.</p>
        </div>
        <div>
            <p class="font-medium mb-1">So với yêu cầu vị trí</p>
            <ul class="space-y-1 text-base-content/80">
                @foreach (\Modules\GapAnalysis\Enums\GapCategory::cases() as $category)
                <li><strong class="font-medium">{{ $category->label() }}:</strong> {{ $category->hint() }}</li>
                @endforeach
            </ul>
        </div>
        <div>
            <p class="font-medium mb-1">Độ tin cậy</p>
            <p class="text-base-content/80">Cho biết kết quả chắc đến đâu: Thấp, Trung bình hoặc Cao. Có thêm minh chứng đã xác minh thì lần chấm sau có căn cứ chắc hơn.</p>
        </div>
    </div>
</details>
