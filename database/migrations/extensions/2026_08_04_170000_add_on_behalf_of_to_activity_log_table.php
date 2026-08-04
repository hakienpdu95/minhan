<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-RBAC-008 (GAP_ANALYSIS_v1.0.md §3.3 OPS-03/RBAC-03): "Audit hành động
 * ủy quyền phải ghi actor và on_behalf_of" — thêm cột vào activity_log hiện có
 * (không tạo bảng audit_events song song — activity_log đã có level/module/action/
 * actor_name/actor_ip/request_id/session_id/subject_label đủ cho SRS-01 §13.1,
 * chỉ thiếu on_behalf_of).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            if (!Schema::hasColumn('activity_log', 'on_behalf_of')) {
                $table->unsignedBigInteger('on_behalf_of')->nullable()->after('causer_id')
                    ->comment('user_id của delegator khi hành động được thực hiện qua Delegation (RBAC-03)');
            }
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            if (Schema::hasColumn('activity_log', 'on_behalf_of')) {
                $table->dropColumn('on_behalf_of');
            }
        });
    }
};
