<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('evidences')) {
            return;
        }

        Schema::create('evidences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index();
            $table->foreignUuid('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignUuid('evidence_source_id')->constrained('evidence_sources')->restrictOnDelete();
            $table->string('title', 255);
            $table->string('evidence_category', 50)->comment('certificate|work_product|performance_log');
            $table->string('intake_status', 20)->default('received')->comment('received|unchecked|format_checked|quarantined|rejected_malware');
            $table->timestamp('received_at')->useCurrent();
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('person_id');
            $table->index('intake_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evidences');
    }
};
