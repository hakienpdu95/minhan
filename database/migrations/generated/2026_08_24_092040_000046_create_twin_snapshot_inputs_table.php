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
        if (Schema::hasTable('twin_snapshot_inputs')) {
            return;
        }

        Schema::create('twin_snapshot_inputs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('snapshot_id');
            $table->string('input_type', 30)->default('appraisal_criterion_result');
            $table->foreignUuid('reference_id');
            $table->decimal('contribution_weight', 10, 4);
            $table->timestamps();
            

            // Indexes
            $table->index('snapshot_id');
            $table->index('reference_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('twin_snapshot_inputs');
    }
};