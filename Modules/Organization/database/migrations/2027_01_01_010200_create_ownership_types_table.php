<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Loại hình sở hữu là danh mục sửa được, không phải enum. Chỉ gắn với tổ chức và nhu cầu tuyển dụng: biểu của Thông tư 18 lấy từ hồ sơ
 * lao động không chia theo loại hình sở hữu nên labor_profiles không có cột này (docs/thiet-ke-buoc-2.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ownership_types')) {
            Schema::create('ownership_types', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->string('code', 30)->unique()->comment('Mã loại hình');
                $table->string('name')->comment('Tên loại hình');
                $table->string('parent_group', 50)->nullable()->index()->comment('Nhóm để tổng hợp');
                $table->boolean('is_active')->default(true)->comment('Còn dùng khi chọn mới');
                $table->timestamps();
            });
        }
        foreach (json_decode(file_get_contents(base_path('datafiles/ownership_types.json')), true, flags: JSON_THROW_ON_ERROR) as $row) {
            DB::table('ownership_types')->where('code', $row['code'])->exists()
                || DB::table('ownership_types')->insert(['id' => (string) Str::uuid7(), ...$row, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        if (! Schema::hasColumn('organizations', 'ownership_type_id')) {
            Schema::table('organizations', fn (Blueprint $table) => $table->foreignUuid('ownership_type_id')->nullable()->comment('Loại hình sở hữu')->constrained('ownership_types')->restrictOnDelete());
        }
        if (! Schema::hasColumn('recruitment_demands', 'ownership_type_code')) {
            Schema::table('recruitment_demands', function (Blueprint $table) {
                $table->string('ownership_type_code', 30)->nullable()->after('needed_by')->comment('Bản chụp mã loại hình sở hữu của tổ chức');
                $table->string('ownership_group', 50)->nullable()->after('ownership_type_code')->comment('Bản chụp nhóm sở hữu');
            });
        }
    }

    public function down(): void
    {
        Schema::table('recruitment_demands', fn (Blueprint $table) => $table->dropColumn(['ownership_type_code', 'ownership_group']));
        Schema::table('organizations', fn (Blueprint $table) => $table->dropConstrainedForeignId('ownership_type_id'));
        Schema::dropIfExists('ownership_types');
    }
};
