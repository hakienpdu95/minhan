<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-ID-001 (GAP_ANALYSIS_v1.0.md §3.3 ID-01): Person = hồ sơ cá nhân độc
 * lập, có thể tồn tại TRƯỚC KHI có user account (person_id != account_id). Song
 * song với `employees` (KHÔNG xóa/thay thế) — xem migration milestone ID-06.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persons', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete()
                ->comment('NULL nếu person chưa có account — person_id KHÁC account_id (SRS01-FR-ID-001)');

            $table->string('legal_name', 255);
            $table->string('display_name', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('national_id_hash', 64)->nullable()->comment('SHA-256(số CCCD) — check uniqueness, không lưu số thật');
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();

            $table->string('status', 20)->default('active');
            $table->string('source', 30)->default('manual');
            $table->foreignId('duplicate_of_person_id')->nullable()->constrained('persons')->nullOnDelete()
                ->comment('Set khi review xác nhận đây là duplicate của person khác — không auto-merge (SRS01-BR-008)');

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'status'], 'idx_persons_status');
            $table->index(['organization_id', 'email'], 'idx_persons_email');
            $table->index(['organization_id', 'national_id_hash'], 'idx_persons_national_id_hash');
            $table->unique(['organization_id', 'user_id'], 'uq_persons_user');
        });

        DB::statement("ALTER TABLE persons ADD CONSTRAINT chk_person_status CHECK (status IN ('active','duplicate_review','archived'))");
        DB::statement("ALTER TABLE persons ADD CONSTRAINT chk_person_source CHECK (source IN ('manual','import','employee_migration'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('persons');
    }
};
