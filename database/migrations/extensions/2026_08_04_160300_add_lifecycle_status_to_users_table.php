<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-ID-003 (GAP_ANALYSIS_v1.0.md §3.3 ID-02): lifecycle CỦA TÀI KHOẢN
 * (Invited/Pending/Active/Suspended/Archived), tách biệt khỏi employment status
 * (employees.status) và account_type (free/org_member/suspended — trục subscription
 * khác, không đổi/xóa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'lifecycle_status')) {
                $table->string('lifecycle_status', 20)->default('active')->after('account_type')
                    ->comment('invited|pending|active|suspended|archived — SRS01-FR-ID-003');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'lifecycle_status')) {
                $table->dropColumn('lifecycle_status');
            }
        });
    }
};
