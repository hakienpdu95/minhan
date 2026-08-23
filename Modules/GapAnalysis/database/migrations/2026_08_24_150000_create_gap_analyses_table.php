<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('gap_analyses')) {
            return;
        }

        Schema::create('gap_analyses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignUuid('role_profile_id')->constrained('role_profiles')->restrictOnDelete();
            $table->foreignUuid('campaign_id')->nullable()->constrained('pilot_campaigns')->nullOnDelete();
            $table->dateTime('analyzed_at');
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['person_id', 'role_profile_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gap_analyses');
    }
};
