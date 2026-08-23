<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rule_version_definitions')) {
            return;
        }

        Schema::create('rule_version_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('rule_version_id')->constrained('scoring_rule_versions')->cascadeOnDelete();
            $table->string('variable_code', 20);
            $table->string('variable_name');
            $table->string('data_type', 20);
            $table->boolean('is_required')->default(true);
            $table->timestamps();

            $table->unique(['rule_version_id', 'variable_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_version_definitions');
    }
};
