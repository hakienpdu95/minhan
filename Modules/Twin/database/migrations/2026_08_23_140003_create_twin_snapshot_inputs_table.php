<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('twin_snapshot_inputs')) {
            return;
        }

        Schema::create('twin_snapshot_inputs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('snapshot_id')->constrained('twin_snapshots')->cascadeOnDelete();
            $table->string('input_type', 30)->default('appraisal_criterion_result');
            $table->foreignUuid('reference_id')->constrained('appraisal_criterion_results')->restrictOnDelete();
            $table->decimal('contribution_weight', 10, 4);
            $table->timestamps();

            $table->index('snapshot_id');
            $table->index('reference_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('twin_snapshot_inputs');
    }
};
