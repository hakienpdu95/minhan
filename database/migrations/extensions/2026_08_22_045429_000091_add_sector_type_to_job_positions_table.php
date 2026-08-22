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
        Schema::table('job_positions', function (Blueprint $table) {
            if (!Schema::hasColumn('job_positions', 'sector_type')) {
                $table->string('sector_type', 20)->default('common')->index()->comment('Phân loại môi trường: public_sector/private_sector/common');
            }
        });
    }

    public function down(): void
    {
        Schema::table('job_positions', function (Blueprint $table) {
            $cols = array_filter(['sector_type'], fn($c) => Schema::hasColumn('job_positions', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};