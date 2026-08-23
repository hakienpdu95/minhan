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
        if (Schema::hasTable('gap_analyses')) {
            return;
        }

        Schema::create('gap_analyses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('person_id');
            $table->foreignUuid('role_profile_id');
            $table->foreignUuid('campaign_id')->nullable();
            $table->dateTime('analyzed_at');
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['person_id', 'role_profile_id', 'status']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('gap_analyses');
    }
};