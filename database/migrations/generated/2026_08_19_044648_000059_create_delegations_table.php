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
        if (Schema::hasTable('delegations')) {
            return;
        }

        Schema::create('delegations', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('delegator_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('delegatee_id')->constrained('users')->restrictOnDelete();
            $table->json('permission_names')->comment('Subset của permission delegator có tại thời điểm tạo — SRS01-BR-013');
            $table->text('reason');
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->string('status', 20)->default('scheduled');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            

            // Indexes
            $table->index(['organization_id', 'delegatee_id', 'status'], 'idx_delegations_delegatee');
            $table->index(['organization_id', 'delegator_id'], 'idx_delegations_delegator');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('delegations');
    }
};