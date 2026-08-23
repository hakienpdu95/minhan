<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->hasForeignKey('competency_domains', 'framework_id')) {
            Schema::table('competency_domains', function (Blueprint $table) {
                $table->dropForeign(['framework_id']);
            });
        }

        if ($this->hasIndex('competency_domains', 'competency_domains_framework_id_code_unique')) {
            Schema::table('competency_domains', function (Blueprint $table) {
                $table->dropUnique(['framework_id', 'code']);
            });
        }

        if (Schema::hasColumn('competency_domains', 'framework_id')) {
            Schema::table('competency_domains', function (Blueprint $table) {
                $table->dropColumn('framework_id');
            });
        }

        if (! Schema::hasColumn('competency_domains', 'owner_org_id')) {
            Schema::table('competency_domains', function (Blueprint $table) {
                $table->uuid('owner_org_id')->nullable()->after('id');
            });
        }

        if (! $this->hasIndex('competency_domains', 'competency_domains_code_unique')) {
            Schema::table('competency_domains', function (Blueprint $table) {
                $table->unique('code');
            });
        }

        if (! Schema::hasColumn('competencies', 'owner_org_id')) {
            Schema::table('competencies', function (Blueprint $table) {
                $table->uuid('owner_org_id')->nullable()->after('domain_id');
            });
        }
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
        Schema::table('competencies', function (Blueprint $table) {
            $table->dropColumn('owner_org_id');
        });

        Schema::table('competency_domains', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('owner_org_id');
            $table->foreignUuid('framework_id')->nullable()->after('id')->constrained('competency_frameworks')->cascadeOnDelete();
            $table->unique(['framework_id', 'code']);
        });
    }
};
