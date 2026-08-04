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
        if (Schema::hasTable('decision_log_entries')) {
            return;
        }

        Schema::create('decision_log_entries', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('open_decision_id')->constrained('open_decisions')->restrictOnDelete();
            $table->text('chosen_option');
            $table->text('rationale')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->useCurrent();
            $table->timestamp('created_at')->nullable();
            

            // Indexes
            $table->index(['organization_id', 'open_decision_id'], 'idx_decision_log_entries_decision');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('decision_log_entries');
    }
};