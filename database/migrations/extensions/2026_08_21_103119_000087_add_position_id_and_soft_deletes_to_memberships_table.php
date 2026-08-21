<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            if (! Schema::hasColumn('memberships', 'position_id')) {
                $table->unsignedBigInteger('position_id')->nullable()->after('role_id');
            }
            if (! Schema::hasColumn('memberships', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            if (Schema::hasColumn('memberships', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
            if (Schema::hasColumn('memberships', 'position_id')) {
                $table->dropColumn('position_id');
            }
        });
    }
};
