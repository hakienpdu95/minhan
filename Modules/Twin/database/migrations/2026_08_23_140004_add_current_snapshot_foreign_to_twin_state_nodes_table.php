<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('twin_state_nodes', function (Blueprint $table) {
            $table->foreign('current_snapshot_id')->references('id')->on('twin_snapshots')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('twin_state_nodes', function (Blueprint $table) {
            $table->dropForeign(['current_snapshot_id']);
        });
    }
};
