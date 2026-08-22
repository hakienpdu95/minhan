<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'org_type')) {
                $table->string('org_type', 30)->nullable()->after('is_system');
            }
            if (! Schema::hasColumn('organizations', 'parent_id')) {
                $table->foreignUuid('parent_id')->nullable()->after('id')->constrained('organizations')->nullOnDelete();
            }
        });

        DB::table('organizations')->where('is_system', true)->update(['org_type' => 'system_admin']);
        DB::table('organizations')->where('is_system', false)->whereNull('org_type')->update(['org_type' => 'enterprise']);

        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasIndex('organizations', 'organizations_org_type_index')) {
                $table->index('org_type', 'organizations_org_type_index');
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (Schema::hasColumn('organizations', 'parent_id')) {
                $table->dropForeign(['parent_id']);
                $table->dropColumn('parent_id');
            }
            if (Schema::hasColumn('organizations', 'org_type')) {
                $table->dropColumn('org_type');
            }
        });
    }
};
