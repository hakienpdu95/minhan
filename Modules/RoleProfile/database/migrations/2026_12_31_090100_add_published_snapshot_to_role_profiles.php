<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bản chụp nội dung lúc ban hành. Trigger không cho sửa bản chụp đã có; còn trống (bản ban hành trước khi có cột này) thì vẫn điền được.
 */
return new class extends Migration
{
    private const TRIGGER = 'role_profiles_snapshot_update';

    public function up(): void
    {
        // Máy chủ từ chối tạo trigger thì cột đã thêm vẫn còn; cấp quyền xong chạy lại được.
        Schema::hasColumn('role_profiles', 'published_snapshot') || Schema::table('role_profiles', function (Blueprint $table) {
            $table->string('position_code_snapshot')->nullable()->after('source_reference')->comment('Mã vị trí lúc ban hành');
            $table->string('position_name_snapshot')->nullable()->after('position_code_snapshot')->comment('Tên vị trí lúc ban hành');
            $table->json('published_snapshot')->nullable()->after('position_name_snapshot')->comment('Toàn bộ nội dung lúc ban hành, theo ProfileContent; không sửa');
        });
        DB::unprepared('DROP TRIGGER IF EXISTS ' . self::TRIGGER);
        DB::unprepared('CREATE TRIGGER ' . self::TRIGGER . " BEFORE UPDATE ON role_profiles FOR EACH ROW
            BEGIN IF OLD.published_snapshot IS NOT NULL AND (NOT (OLD.published_snapshot <=> NEW.published_snapshot) OR NOT (OLD.position_code_snapshot <=> NEW.position_code_snapshot) OR NOT (OLD.position_name_snapshot <=> NEW.position_name_snapshot))
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ban chup luc ban hanh khong duoc sua.'; END IF; END");
    }

    public function down(): void
    {
        if (DB::table('role_profiles')->whereNotNull('published_snapshot')->exists()) {
            throw new RuntimeException('Đã có bản chụp lúc ban hành. Lùi bước này sẽ mất dữ liệu không dựng lại được; hãy sao lưu và tự xóa trước nếu thật sự muốn.');
        }
        DB::unprepared('DROP TRIGGER IF EXISTS ' . self::TRIGGER);
        Schema::table('role_profiles', fn (Blueprint $table) => $table->dropColumn(['position_code_snapshot', 'position_name_snapshot', 'published_snapshot']));
    }
};
