<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'status')) {
                $table->string('status', 20)->default('active')->after('email');
            }
        });

        if (Schema::hasColumn('users', 'account_type') && Schema::hasColumn('users', 'is_active')) {
            DB::table('users')
                ->where(function ($q) {
                    $q->where('is_active', false)->orWhere('account_type', 'suspended');
                })
                ->update(['status' => 'suspended']);
        }

        if (! Schema::hasIndex('users', 'users_status_index')) {
            Schema::table('users', function (Blueprint $table) {
                $table->index('status', 'users_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'status')) {
                $table->dropColumn('status');
            }
        });
    }
};
