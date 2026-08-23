<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('role_profile_competencies', 'competency_id')
            && ! $this->hasForeignKey('role_profile_competencies', 'competency_id')) {
            Schema::table('role_profile_competencies', function (Blueprint $table) {
                $table->foreign('competency_id')->references('id')->on('competencies')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('role_profile_competencies', function (Blueprint $table) {
            $table->dropForeign(['competency_id']);
        });
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (in_array($column, $fk['columns'], true)) {
                return true;
            }
        }

        return false;
    }
};
