<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-RBAC-005/RBAC-004 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-04): two-person
 * approval khi gán role nhạy cảm — record-level gate (Draft/PendingApproval->Active),
 * theo đúng khuyến nghị §4.7 (ringlesoft chỉ hợp record-level, ở đây dùng field
 * đơn giản hơn — package cần định nghĩa flow phức tạp hơn mức cần cho 1 field).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_role_scopes', function (Blueprint $table) {
            if (!Schema::hasColumn('user_role_scopes', 'approval_status')) {
                $table->string('approval_status', 20)->default('approved')->after('role_id')
                    ->comment('pending_approval|approved|rejected — pending nếu role nhạy cảm cần 2 người (RBAC-04)');
            }
            if (!Schema::hasColumn('user_role_scopes', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->after('approval_status')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('user_role_scopes', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
        });

        DB::statement("ALTER TABLE user_role_scopes ADD CONSTRAINT chk_urs_approval_status CHECK (approval_status IN ('pending_approval','approved','rejected'))");
    }

    public function down(): void
    {
        Schema::table('user_role_scopes', function (Blueprint $table) {
            $cols = array_filter(['approval_status', 'approved_by', 'approved_at'], fn ($c) => Schema::hasColumn('user_role_scopes', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};
