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
        if (Schema::hasTable('evidence_mappings')) {
            return;
        }

        Schema::create('evidence_mappings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('person_id')->constrained('persons')->cascadeOnDelete();
            $table->uuid('evidence_id')->nullable()->comment('Treo — chờ bảng minh chứng thật ở Module 3 EVM, chưa FK');
            $table->foreignUuid('competency_id')->constrained('competencies')->cascadeOnDelete();
            $table->foreignUuid('rule_family_id')->constrained('scoring_rule_families')->restrictOnDelete();
            $table->foreignUuid('rule_version_id')->constrained('scoring_rule_versions')->restrictOnDelete();
            $table->foreignUuid('framework_version_id')->constrained('competency_frameworks')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete()->comment('Denormalized — toi uu bao cao/RLS theo to chuc, tranh JOIN qua memberships');
            $table->string('status', 20)->default('active')->comment('active|superseded|retired');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['person_id', 'competency_id']);
            $table->index('rule_version_id');
            $table->index('organization_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_mappings');
    }
};