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
        if (Schema::hasTable('twin_snapshots')) {
            return;
        }

        Schema::create('twin_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('state_node_id');
            $table->foreignUuid('predecessor_snapshot_id')->nullable();
            $table->unsignedInteger('version_number');
            $table->foreignUuid('trigger_event_id');
            $table->foreignUuid('framework_version_id');
            $table->foreignUuid('scoring_rule_version_id');
            $table->foreignUuid('proficiency_level_id')->nullable();
            $table->decimal('numeric_score', 5, 2)->nullable();
            $table->unsignedTinyInteger('confidence_level')->nullable();
            $table->string('snapshot_hash', 64);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['state_node_id', 'version_number']);
            $table->index('snapshot_hash');
            $table->index(['state_node_id', 'status']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('twin_snapshots');
    }
};