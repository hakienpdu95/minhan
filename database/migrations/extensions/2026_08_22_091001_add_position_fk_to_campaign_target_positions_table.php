<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_target_positions', function (Blueprint $table) {
            $table->foreign('position_id')->references('id')->on('job_positions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_target_positions', function (Blueprint $table) {
            $table->dropForeign(['position_id']);
        });
    }
};
