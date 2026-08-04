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
        if (Schema::hasTable('open_decisions')) {
            return;
        }

        Schema::create('open_decisions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('register_source', 20);
            $table->text('question');
            $table->json('options')->nullable();
            $table->string('owner_label', 150)->nullable();
            $table->string('deadline_label', 100)->nullable();
            $table->string('priority_band', 20);
            $table->string('blocked_work_items', 255)->nullable();
            $table->string('status', 20)->default('open');
            $table->string('source_doc_ref', 150)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['organization_id', 'code'], 'uq_open_decision_code');
            $table->index(['organization_id', 'status'], 'idx_open_decisions_status');
            $table->index(['organization_id', 'priority_band'], 'idx_open_decisions_priority_band');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('open_decisions');
    }
};