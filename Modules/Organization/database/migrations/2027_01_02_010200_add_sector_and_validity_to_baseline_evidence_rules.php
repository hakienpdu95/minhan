<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Gợi ý minh chứng khác nhau giữa cơ quan và doanh nghiệp, và có thời hạn dùng. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::hasColumn('baseline_evidence_rules', 'sector_type') || Schema::table('baseline_evidence_rules', function (Blueprint $table) {
            $table->string('sector_type', 20)->default('common')->after('evidence_type')->comment('public_sector/private_sector/common, như job_positions');
            $table->unsignedSmallInteger('valid_months')->nullable()->after('description')->comment('Số tháng nên dùng; null = theo ngày ghi trên giấy');
        });
        DB::statement('ALTER TABLE baseline_evidence_rules DROP CONSTRAINT IF EXISTS baseline_evidence_rules_sector');
        DB::statement("ALTER TABLE baseline_evidence_rules ADD CONSTRAINT baseline_evidence_rules_sector CHECK (sector_type IN ('public_sector', 'private_sector', 'common'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE baseline_evidence_rules DROP CONSTRAINT IF EXISTS baseline_evidence_rules_sector');
        Schema::table('baseline_evidence_rules', fn (Blueprint $table) => $table->dropColumn(['sector_type', 'valid_months']));
    }
};
