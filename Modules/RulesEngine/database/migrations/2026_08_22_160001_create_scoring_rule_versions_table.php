<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('scoring_rule_versions')) {
            return;
        }

        Schema::create('scoring_rule_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rule_family_id')->constrained('scoring_rule_families')->cascadeOnDelete();
            $table->string('version_number', 20);
            $table->string('rule_template_code', 50);
            $table->string('status', 20)->default('draft');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['rule_family_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scoring_rule_versions');
    }
};
