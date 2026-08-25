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
        if (Schema::hasTable('universities')) {
            return;
        }

        Schema::create('universities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->unique()->index()->comment('Mã trường (VD: VNU, QHL, QHQ)');
            $table->string('name', 255)->comment('Tên trường học');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái hoạt động');
            $table->timestamps();
            

            // Indexes
            $table->index(['code', 'is_active']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('universities');
    }
};