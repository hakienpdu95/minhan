<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_members', function (Blueprint $table) {
            if (! Schema::hasColumn('organization_members', 'department')) {
                $table->string('department', 50)->nullable()->after('role');
            }
        });

        if (Schema::hasColumn('users', 'department')) {
            DB::table('organization_members')
                ->join('users', 'users.id', '=', 'organization_members.user_id')
                ->whereNotNull('users.department')
                ->select('organization_members.id', 'users.department')
                ->orderBy('organization_members.id')
                ->chunk(500, function ($rows) {
                    foreach ($rows as $row) {
                        DB::table('organization_members')
                            ->where('id', $row->id)
                            ->update(['department' => $row->department]);
                    }
                });
        }

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'department')) {
                $table->dropColumn('department');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'department')) {
                $table->string('department', 50)->nullable();
            }
        });

        if (Schema::hasColumn('organization_members', 'department')) {
            DB::table('organization_members')
                ->whereNotNull('department')
                ->select('user_id', 'department')
                ->orderBy('id')
                ->chunk(500, function ($rows) {
                    foreach ($rows as $row) {
                        DB::table('users')
                            ->where('id', $row->user_id)
                            ->update(['department' => $row->department]);
                    }
                });
        }

        Schema::table('organization_members', function (Blueprint $table) {
            if (Schema::hasColumn('organization_members', 'department')) {
                $table->dropColumn('department');
            }
        });
    }
};
