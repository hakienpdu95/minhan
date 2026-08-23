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
        Schema::table('competency_domains', function (Blueprint $table) {
            if (!Schema::hasIndex('competency_domains', 'competency_domains_code_unique')) {
                $table->unique('code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('competency_domains', function (Blueprint $table) {
            $cols = array_filter([], fn($c) => Schema::hasColumn('competency_domains', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};