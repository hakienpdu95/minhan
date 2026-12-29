<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('persons')) {
            Schema::table('persons', fn (Blueprint $table) => $table->uuid('user_id')->nullable()->change());
        }
    }

    public function down(): void
    {
        if (DB::table('persons')->whereNull('user_id')->exists()) {
            throw new RuntimeException('Còn người không có tài khoản trong persons — không thể bắt buộc user_id trở lại.');
        }

        Schema::table('persons', fn (Blueprint $table) => $table->uuid('user_id')->nullable(false)->change());
    }
};
