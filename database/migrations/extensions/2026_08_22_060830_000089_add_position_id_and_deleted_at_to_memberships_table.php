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
        Schema::table('memberships', function (Blueprint $table) {
            if (!Schema::hasColumn('memberships', 'position_id')) {
                $table->foreignUuid('position_id')->nullable()->constrained('job_positions')->nullOnDelete();
            }
            if (!Schema::hasColumn('memberships', 'deleted_at')) {
                $table->timestamp('deleted_at')->nullable()->after('position_id')->comment('Thời gian xóa mềm');
            }
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            if (Schema::hasColumn('memberships', 'position_id')) $table->dropForeign(['position_id']);
            $cols = array_filter(['position_id', 'deleted_at'], fn($c) => Schema::hasColumn('memberships', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};