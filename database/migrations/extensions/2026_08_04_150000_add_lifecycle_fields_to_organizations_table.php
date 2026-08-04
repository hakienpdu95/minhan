<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-ORG-001/003/006 (GAP_ANALYSIS_v1.0.md §3.3 ORG-01):
 * code duy nhất tách khỏi slug, locale/timezone/purpose/retention_policy_id,
 * status lifecycle mở rộng (xem OrganizationStatus enum).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (!Schema::hasColumn('organizations', 'code')) {
                $table->string('code', 30)->nullable()->unique()->after('slug')
                    ->comment('Mã tổ chức nghiệp vụ — khác slug (dùng cho URL); backfill dần qua Organization Setup');
            }
            if (!Schema::hasColumn('organizations', 'locale')) {
                $table->string('locale', 10)->nullable()->after('settings');
            }
            if (!Schema::hasColumn('organizations', 'timezone')) {
                $table->string('timezone', 50)->nullable()->after('locale');
            }
            if (!Schema::hasColumn('organizations', 'purpose')) {
                $table->text('purpose')->nullable()->after('timezone')
                    ->comment('Mục đích sử dụng hệ thống — dùng cho privacy/purpose limitation (SRS-01 §13.2)');
            }
            if (!Schema::hasColumn('organizations', 'retention_policy_id')) {
                $table->string('retention_policy_id', 50)->nullable()->after('purpose')
                    ->comment('Tham chiếu retention class — chưa có bảng policy riêng, dùng string key tạm');
            }
            if (!Schema::hasColumn('organizations', 'activated_at')) {
                $table->timestamp('activated_at')->nullable()->after('retention_policy_id')
                    ->comment('Thời điểm chuyển Active lần đầu — mốc cho deployment snapshot đầu tiên');
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $cols = array_filter(
                ['code', 'locale', 'timezone', 'purpose', 'retention_policy_id', 'activated_at'],
                fn ($c) => Schema::hasColumn('organizations', $c)
            );
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};
