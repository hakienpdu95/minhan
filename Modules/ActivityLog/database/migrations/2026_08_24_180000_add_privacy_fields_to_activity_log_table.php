<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('activity_log', 'acting_role')) {
            return;
        }

        Schema::table('activity_log', function (Blueprint $table) {
            $table->string('acting_role', 60)->nullable()->after('actor_ip');
            $table->string('purpose', 255)->nullable()->after('acting_role');
            $table->string('result', 20)->default('ALLOWED')->after('purpose');

            $table->index('result');
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->dropIndex(['result']);
            $table->dropColumn(['acting_role', 'purpose', 'result']);
        });
    }
};
