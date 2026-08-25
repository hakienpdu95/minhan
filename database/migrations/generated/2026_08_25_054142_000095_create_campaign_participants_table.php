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
        if (Schema::hasTable('campaign_participants')) {
            return;
        }

        Schema::create('campaign_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('campaign_id')->constrained('pilot_campaigns')->cascadeOnDelete();
            $table->foreignUuid('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignUuid('target_position_id')->nullable()->constrained('job_positions')->nullOnDelete();
            $table->string('status', 20)->default('invited');
            $table->dateTime('invited_at');
            $table->dateTime('responded_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('consented_at')->nullable();
            $table->string('consent_version', 50)->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['campaign_id', 'person_id']);
            $table->index(['campaign_id', 'status']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_participants');
    }
};