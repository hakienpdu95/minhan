<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competency_domains', function (Blueprint $table) {
            $table->dropForeign(['framework_id']);
        });

        Schema::table('competency_domains', function (Blueprint $table) {
            $table->dropUnique(['framework_id', 'code']);
        });

        Schema::table('competency_domains', function (Blueprint $table) {
            $table->dropColumn('framework_id');
            $table->uuid('owner_org_id')->nullable()->after('id');
            $table->unique('code');
        });

        Schema::table('competencies', function (Blueprint $table) {
            $table->uuid('owner_org_id')->nullable()->after('domain_id');
        });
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
