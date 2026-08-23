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
        Schema::table('twin_snapshots', function (Blueprint $table) {
            if (!Schema::hasColumn('twin_snapshots', 'has_invalidated_inputs')) {
                $table->boolean('has_invalidated_inputs')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('twin_snapshots', function (Blueprint $table) {
            $cols = array_filter(['has_invalidated_inputs'], fn($c) => Schema::hasColumn('twin_snapshots', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};