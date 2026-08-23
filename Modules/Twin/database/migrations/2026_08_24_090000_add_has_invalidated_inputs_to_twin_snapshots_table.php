<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('twin_snapshots', 'has_invalidated_inputs')) {
            return;
        }

        Schema::table('twin_snapshots', function (Blueprint $table) {
            $table->boolean('has_invalidated_inputs')->default(false)->after('snapshot_hash');
        });
    }

    public function down(): void
    {
        Schema::table('twin_snapshots', function (Blueprint $table) {
            $table->dropColumn('has_invalidated_inputs');
        });
    }
};
