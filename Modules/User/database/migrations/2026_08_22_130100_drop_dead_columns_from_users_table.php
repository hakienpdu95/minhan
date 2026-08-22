<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'branch_id',
        'department_id',
        'national_id_hash',
        'account_type',
        'is_active',
        'current_org_id',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasIndex('users', 'users_account_type_index')) {
                $table->dropIndex('users_account_type_index');
            }

            $cols = array_values(array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('users', $c)));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'branch_id')) {
                $table->unsignedBigInteger('branch_id')->nullable();
            }
            if (! Schema::hasColumn('users', 'department_id')) {
                $table->unsignedBigInteger('department_id')->nullable();
            }
            if (! Schema::hasColumn('users', 'national_id_hash')) {
                $table->string('national_id_hash', 64)->nullable();
            }
            if (! Schema::hasColumn('users', 'account_type')) {
                $table->string('account_type', 20)->default('free');
            }
            if (! Schema::hasColumn('users', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
            if (! Schema::hasColumn('users', 'current_org_id')) {
                $table->unsignedBigInteger('current_org_id')->nullable();
            }
        });
    }
};
