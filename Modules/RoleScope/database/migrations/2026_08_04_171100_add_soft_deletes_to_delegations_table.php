<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Delegation extends TenantAwareModel (bundle SoftDeletes) — migration gốc thiếu cột. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delegations', function (Blueprint $table) {
            if (!Schema::hasColumn('delegations', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('delegations', function (Blueprint $table) {
            if (Schema::hasColumn('delegations', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
