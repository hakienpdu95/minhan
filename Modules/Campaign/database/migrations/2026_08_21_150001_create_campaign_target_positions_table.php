<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campaign_target_positions')) {
            return;
        }

        Schema::create('campaign_target_positions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('pilot_campaigns')->cascadeOnDelete();
            $table->uuid('position_id')->nullable();
            $table->unsignedInteger('target_quota')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_target_positions');
    }
};
