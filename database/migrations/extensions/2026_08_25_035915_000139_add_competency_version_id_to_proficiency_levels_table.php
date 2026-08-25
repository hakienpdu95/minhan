<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('proficiency_levels', function (Blueprint $table) {
            if (!Schema::hasColumn('proficiency_levels', 'competency_version_id')) {
                $table->foreignUuid('competency_version_id')->nullable();
            }
            if (!Schema::hasIndex('proficiency_levels', 'proficiency_levels_competency_version_id_level_value_unique')) {
                $table->unique(['competency_version_id', 'level_value']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('proficiency_levels', function (Blueprint $table) {
            $cols = array_filter(['competency_version_id'], fn($c) => Schema::hasColumn('proficiency_levels', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};