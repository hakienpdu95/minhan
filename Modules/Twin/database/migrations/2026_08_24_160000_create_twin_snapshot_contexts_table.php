<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('twin_snapshot_contexts')) {
            return;
        }

        Schema::create('twin_snapshot_contexts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('snapshot_id')->unique()->constrained('twin_snapshots')->cascadeOnDelete();
            $table->foreignUuid('organization_relationship_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('twin_snapshot_contexts');
    }
};
