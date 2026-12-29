<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('persons')) {
            return;
        }

        Schema::create('persons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('user_id')->nullable()->unique()->constrained('users')->cascadeOnDelete()->comment('Tài khoản đăng nhập — null với người lao động được điều tra, không có tài khoản');
            $table->string('full_name');
            $table->string('avatar_url')->nullable();
            $table->boolean('is_independent')->default(true);
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('persons');
    }
};