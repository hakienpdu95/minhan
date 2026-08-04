<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-ID-004, SRS01-FR-OPS-005 (GAP_ANALYSIS_v1.0.md §3.3 ID-03): token
 * one-time, chỉ lưu hash (SRS01-BR-016: "không lưu plaintext"), revoke khi resend.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('persons')->nullOnDelete();

            $table->string('email', 255);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('proposed_role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();

            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'status'], 'idx_invitations_status');
            $table->index(['organization_id', 'email'], 'idx_invitations_email');
        });

        DB::statement("ALTER TABLE invitations ADD CONSTRAINT chk_invitation_status CHECK (status IN ('pending','accepted','expired','revoked'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
