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
        if (Schema::hasTable('campaign_target_positions')) {
            return;
        }

        Schema::create('campaign_target_positions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('campaign_id')->constrained('pilot_campaigns')->cascadeOnDelete();
            $table->foreignUuid('position_id')->nullable()->constrained('job_positions')->nullOnDelete();
            $table->unsignedInteger('target_quota')->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index('campaign_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_target_positions');
    }
};