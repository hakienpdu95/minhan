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
        Schema::table('role_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('role_profiles', 'review_cycle_months')) {
                $table->unsignedSmallInteger('review_cycle_months')->nullable()->comment('Chu kỳ rà soát hồ sơ (số tháng)');
            }
            if (!Schema::hasColumn('role_profiles', 'approver_id')) {
                $table->foreignUuid('approver_id')->nullable()->constrained('users')->nullOnDelete()->after('review_cycle_months')->comment('Người phê duyệt phiên bản này');
            }
        });
    }

    public function down(): void
    {
        Schema::table('role_profiles', function (Blueprint $table) {
            if (Schema::hasColumn('role_profiles', 'approver_id')) $table->dropForeign(['approver_id']);
            $cols = array_filter(['review_cycle_months', 'approver_id'], fn($c) => Schema::hasColumn('role_profiles', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};