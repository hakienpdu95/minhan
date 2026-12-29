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
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'organization_id')) {
                $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete()->after('email')->comment('Thuộc tổ chức nào — null nếu super-admin');
            }
            if (!Schema::hasColumn('users', 'last_active_at')) {
                $table->timestamp('last_active_at')->nullable()->after('organization_id')->comment('Lần hoạt động cuối cùng');
            }
            if (!Schema::hasIndex('users', 'users_organization_id_index')) {
                $table->index('organization_id');
            }
            if (!Schema::hasColumn('users', 'trust_level')) {
                $table->unsignedTinyInteger('trust_level')->default(0)->after('last_active_at')->comment('0=unverified, 1=email, 3=cccd, 4=cccd_biometric');
            }
            if (!Schema::hasIndex('users', 'users_trust_level_index')) {
                $table->index('trust_level', 'users_trust_level_index');
            }
            if (!Schema::hasColumn('users', 'status')) {
                $table->string('status', 20)->default('active')->after('trust_level');
            }
            if (!Schema::hasIndex('users', 'users_status_index')) {
                $table->index('status', 'users_status_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'organization_id')) $table->dropForeign(['organization_id']);
            $cols = array_filter(['organization_id', 'last_active_at', 'trust_level', 'status'], fn($c) => Schema::hasColumn('users', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};