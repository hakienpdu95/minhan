<?php

namespace Modules\Evidence\Contracts;

use Modules\Evidence\Scanning\ScanVerdict;

/** Máy quét mã độc. Chọn bằng config('evidence.scanner'); thêm máy quét mới thì khai ở EvidenceServiceProvider, không sửa luồng nhận tệp. */
interface FileScannerInterface
{
    /** Tên lưu vào lịch sử quét. */
    public function name(): string;

    /** Không quét được thì trả về lỗi hoặc ném ngoại lệ, không bao giờ trả "sạch". */
    public function scan(string $absolutePath): ScanVerdict;
}
