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
        if (Schema::hasTable('deliverable_signatures')) {
            return;
        }

        Schema::create('deliverable_signatures', function (Blueprint $table) {
            $table->id();
            $table->uuid()->nullable()->unique()->comment('Public UUID — expose ra ngoài, không phải PK');
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('deliverable_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deliverable_version_id')->constrained('deliverable_versions')->restrictOnDelete();
            $table->foreignId('signed_by')->constrained('users')->restrictOnDelete();
            $table->string('provider', 40);
            $table->string('algorithm', 40);
            $table->string('content_hash', 64);
            $table->text('signature');
            $table->string('public_key_fingerprint', 64)->nullable();
            $table->timestamp('signed_at')->useCurrent();
            $table->timestamps();
            

            // Indexes
            $table->index(['deliverable_id', 'signed_at']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('deliverable_signatures');
    }
};