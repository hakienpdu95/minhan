<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_role_scopes', function (Blueprint $table) {
            if (!Schema::hasColumn('user_role_scopes', 'deleted_at')) {
                $table->timestamp('deleted_at')->nullable()->comment('Thời gian xóa mềm');
            }
            if (!Schema::hasColumn('user_role_scopes', 'approval_status')) {
                $table->string('approval_status', 20)->default('approved')->after('deleted_at')->comment('pending_approval|approved|rejected — pending nếu role nhạy cảm cần 2 người (RBAC-04)');
            }
            if (!Schema::hasColumn('user_role_scopes', 'approved_by')) {
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete()->after('approval_status');
            }
            if (!Schema::hasColumn('user_role_scopes', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_role_scopes', function (Blueprint $table) {
            if (Schema::hasColumn('user_role_scopes', 'approved_by')) $table->dropForeign(['approved_by']);
            $cols = array_filter(['deleted_at', 'approval_status', 'approved_by', 'approved_at'], fn($c) => Schema::hasColumn('user_role_scopes', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};