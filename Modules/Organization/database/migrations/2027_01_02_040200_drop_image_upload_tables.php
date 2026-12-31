<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gỡ cụm tải ảnh dùng chung: không màn hình nào dùng, trừ ảnh chèn trong mô tả đơn vị, mà ảnh đó không bao giờ được gắn vào đơn vị nên bị
 * lệnh dọn xóa sau 72 giờ. Tệp minh chứng nằm ở evidence_files, không liên quan. Còn dòng nào thì dừng, không tự xóa.
 */
return new class extends Migration
{
    private const TABLES = ['media', 'jodit_drafts', 'filepond_drafts'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Bảng {$table} còn dữ liệu. Sao lưu rồi xóa tay các dòng đó trước khi chạy lại migration này.");
            }
        }
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
};
