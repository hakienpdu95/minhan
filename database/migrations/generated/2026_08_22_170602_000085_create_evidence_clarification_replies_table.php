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
        if (Schema::hasTable('evidence_clarification_replies')) {
            return;
        }

        Schema::create('evidence_clarification_replies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('request_id')->constrained('evidence_clarification_requests')->cascadeOnDelete();
            $table->foreignUuid('sender_id')->constrained('persons')->cascadeOnDelete();
            $table->text('content');
            $table->foreignUuid('attached_evidence_file_id')->nullable()->constrained('evidence_files')->nullOnDelete()->comment('Nếu cá nhân upload file bổ sung');
            $table->dateTime('sent_at');
            $table->timestamps();
            

            // Indexes
            $table->index('request_id');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_clarification_replies');
    }
};