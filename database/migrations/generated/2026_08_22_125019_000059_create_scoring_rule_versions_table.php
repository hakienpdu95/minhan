<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('scoring_rule_versions')) {
            return;
        }

        Schema::create('scoring_rule_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('rule_family_id')->constrained('scoring_rule_families')->cascadeOnDelete();
            $table->string('version_number', 20)->comment('VD: v1.0, v1.1');
            $table->string('rule_template_code', 50)->comment('Mã công thức lập trình sẵn trong RulesEngine (VD: weighted_average, simple_average) — KHONG phai chuoi cong thuc tu do');
            $table->string('status', 20)->default('draft')->comment('draft|review|active|retired');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['rule_family_id', 'version_number']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('scoring_rule_versions');
    }
};