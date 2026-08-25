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
        if (Schema::hasTable('twin_update_events')) {
            return;
        }

        Schema::create('twin_update_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('event_type', 30)->default('appraisal_form_completed');
            $table->string('source_object_type', 30)->default('appraisal_form');
            $table->uuid('source_object_id');
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();
            

            // Indexes
            $table->index(['source_object_type', 'source_object_id']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('twin_update_events');
    }
};