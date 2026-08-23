<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('proficiency_levels', 'competency_version_id')) {
            Schema::table('proficiency_levels', function (Blueprint $table) {
                $table->foreignUuid('competency_version_id')->nullable()->after('competency_id')
                    ->constrained('competency_versions')->cascadeOnDelete();
            });
        }

        if (DB::table('proficiency_levels')->whereNull('competency_version_id')->exists()) {
            $versionByCompetency = DB::table('competency_versions')
                ->where('version_number', '1.0')
                ->pluck('id', 'competency_id');

            foreach (DB::table('proficiency_levels')->whereNull('competency_version_id')->get() as $level) {
                DB::table('proficiency_levels')
                    ->where('id', $level->id)
                    ->update(['competency_version_id' => $versionByCompetency[$level->competency_id] ?? null]);
            }
        }

        if ($this->columnIsNullable('proficiency_levels', 'competency_version_id')) {
            Schema::table('proficiency_levels', function (Blueprint $table) {
                $table->foreignUuid('competency_version_id')->nullable(false)->change();
            });
        }

        if ($this->hasForeignKey('proficiency_levels', 'competency_id')) {
            Schema::table('proficiency_levels', function (Blueprint $table) {
                $table->dropForeign(['competency_id']);
            });
        }

        if ($this->hasIndex('proficiency_levels', 'proficiency_levels_competency_id_level_value_unique')) {
            Schema::table('proficiency_levels', function (Blueprint $table) {
                $table->dropUnique(['competency_id', 'level_value']);
            });
        }

        if (Schema::hasColumn('proficiency_levels', 'competency_id')) {
            Schema::table('proficiency_levels', function (Blueprint $table) {
                $table->dropColumn('competency_id');
            });
        }

        if (! $this->hasIndex('proficiency_levels', 'proficiency_levels_competency_version_id_level_value_unique')) {
            Schema::table('proficiency_levels', function (Blueprint $table) {
                $table->unique(['competency_version_id', 'level_value']);
            });
        }
    }

    private function columnIsNullable(string $table, string $column): bool
    {
        foreach (Schema::getColumns($table) as $col) {
            if ($col['name'] === $column) {
                return $col['nullable'];
            }
        }

        return false;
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

    private function hasIndex(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if ($index['name'] === $indexName) {
                return true;
            }
        }

        return false;
    }

    public function down(): void
    {
        Schema::table('proficiency_levels', function (Blueprint $table) {
            $table->dropForeign(['competency_version_id']);
            $table->dropColumn('competency_version_id');
        });
    }
};
