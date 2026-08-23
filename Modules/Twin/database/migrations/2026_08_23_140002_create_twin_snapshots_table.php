<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('twin_snapshots')) {
            return;
        }

        Schema::create('twin_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('state_node_id')->constrained('twin_state_nodes')->cascadeOnDelete();
            $table->foreignUuid('predecessor_snapshot_id')->nullable()->constrained('twin_snapshots')->nullOnDelete();
            $table->unsignedInteger('version_number');
            $table->foreignUuid('trigger_event_id')->constrained('twin_update_events')->restrictOnDelete();
            $table->foreignUuid('framework_version_id')->constrained('competency_frameworks')->restrictOnDelete();
            $table->foreignUuid('scoring_rule_version_id')->constrained('scoring_rule_versions')->restrictOnDelete();
            $table->foreignUuid('proficiency_level_id')->nullable()->constrained('proficiency_levels')->nullOnDelete();
            $table->decimal('numeric_score', 5, 2)->nullable();
            $table->unsignedTinyInteger('confidence_level')->nullable();
            $table->string('snapshot_hash', 64);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();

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
