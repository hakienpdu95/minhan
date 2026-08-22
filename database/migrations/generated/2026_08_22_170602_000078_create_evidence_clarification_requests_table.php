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
        if (Schema::hasTable('evidence_clarification_requests')) {
            return;
        }

        Schema::create('evidence_clarification_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('evidence_id')->constrained('evidences')->cascadeOnDelete();
            $table->foreignUuid('requester_id')->constrained('persons')->cascadeOnDelete();
            $table->string('request_type', 30)->comment('missing_file|unreadable|need_more_context');
            $table->string('title', 255);
            $table->string('status', 20)->default('open')->comment('open|answered|resolved|closed');
            $table->dateTime('due_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index('evidence_id');
            $table->index('status');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_clarification_requests');
    }
};