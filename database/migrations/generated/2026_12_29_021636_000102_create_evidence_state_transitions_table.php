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
        if (Schema::hasTable('evidence_state_transitions')) {
            return;
        }

        Schema::create('evidence_state_transitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('evidence_id')->constrained('evidences')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable()->comment('Null ở dòng đầu tiên');
            $table->string('to_status', 20);
            $table->foreignUuid('transitioned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('transition_reason', 255)->nullable()->comment('Bắt buộc ở tầng validation khi to_status = rejected|revoked');
            $table->dateTime('transitioned_at');
            $table->timestamps();
            

            // Indexes
            $table->index('evidence_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_state_transitions');
    }
};