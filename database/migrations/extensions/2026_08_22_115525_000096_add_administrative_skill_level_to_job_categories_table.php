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
        Schema::table('job_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('job_categories', 'administrative_skill_level')) {
                $table->string('administrative_skill_level', 20)->nullable()->comment('Cấp độ trình độ học vấn/chuyên môn theo QĐ 34/2020/QĐ-TTg — KHÔNG PHẢI thang thành thạo M1-M5');
            }
        });
    }

    public function down(): void
    {
        Schema::table('job_categories', function (Blueprint $table) {
            $cols = array_filter(['administrative_skill_level'], fn($c) => Schema::hasColumn('job_categories', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};