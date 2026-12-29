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
        if (Schema::hasTable('evidence_verifications')) {
            return;
        }

        Schema::create('evidence_verifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('evidence_id')->constrained('evidences')->cascadeOnDelete();
            $table->foreignUuid('verifier_person_id')->nullable()->constrained('persons')->nullOnDelete();
            $table->string('verification_method', 20)->nullable()->comment('manual_review|system_auto|ai_assisted');
            $table->string('verification_status', 20)->default('pending')->comment('pending|verified|partially_verified|rejected|revoked|expired');
            $table->dateTime('verified_at')->nullable();
            $table->date('expiry_date')->nullable();
            $table->text('internal_notes')->nullable()->comment('Ghi chú nội bộ — người nộp minh chứng không nhìn thấy');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique('evidence_id');
            $table->index('verification_status');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_verifications');
    }
};