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
        Schema::table('role_profile_tasks', function (Blueprint $table) {
            if (!Schema::hasColumn('role_profile_tasks', 'complexity_level')) {
                $table->string('complexity_level', 20)->nullable()->comment('Độ phức tạp của nhiệm vụ');
            }
            if (!Schema::hasColumn('role_profile_tasks', 'risk_level')) {
                $table->string('risk_level', 20)->nullable()->after('complexity_level')->comment('Độ rủi ro của nhiệm vụ');
            }
        });
    }

    public function down(): void
    {
        Schema::table('role_profile_tasks', function (Blueprint $table) {
            $cols = array_filter(['complexity_level', 'risk_level'], fn($c) => Schema::hasColumn('role_profile_tasks', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};