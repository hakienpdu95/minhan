<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // DB dựng lại từ JSON đã có sẵn khóa ngoại này.
        if (Schema::hasTable('labor_profiles') && Schema::hasTable('data_sources') && ! $this->linked()) {
            Schema::table('labor_profiles', fn (Blueprint $table) => $table->foreign('source_id')->references('id')->on('data_sources')->restrictOnDelete());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('labor_profiles') && $this->linked()) {
            Schema::table('labor_profiles', fn (Blueprint $table) => $table->dropForeign(['source_id']));
        }
    }

    private function linked(): bool
    {
        return collect(Schema::getForeignKeys('labor_profiles'))->contains(fn ($key) => $key['columns'] === ['source_id']);
    }
};
