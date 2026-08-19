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
        if (Schema::hasTable('persons')) {
            return;
        }

        Schema::create('persons', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete()->comment('NULL nếu person chưa có account — person_id KHÁC account_id (SRS01-FR-ID-001)');
            $table->string('legal_name', 255);
            $table->string('display_name', 255)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('national_id_hash', 64)->nullable()->comment('SHA-256(số CCCD) — check uniqueness, không lưu số thật');
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('source', 30)->default('manual');
            $table->foreignId('duplicate_of_person_id')->nullable()->constrained('persons')->nullOnDelete()->comment('Set khi review xác nhận đây là duplicate của person khác — không auto-merge (SRS01-BR-008)');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['organization_id', 'status'], 'idx_persons_status');
            $table->index(['organization_id', 'email'], 'idx_persons_email');
            $table->index(['organization_id', 'national_id_hash'], 'idx_persons_national_id_hash');
            $table->unique(['organization_id', 'user_id'], 'uq_persons_user');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('persons');
    }
};