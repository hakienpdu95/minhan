<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('baseline_evidence_rules')) {
            return;
        }

        Schema::create('baseline_evidence_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('criterion_id')->constrained('criteria')->cascadeOnDelete();
            $table->string('evidence_type', 30);
            $table->string('description')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('criterion_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('baseline_evidence_rules');
    }
};
