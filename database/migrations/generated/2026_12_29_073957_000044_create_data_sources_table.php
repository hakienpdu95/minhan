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
        if (Schema::hasTable('data_sources')) {
            return;
        }

        Schema::create('data_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->unique()->comment('Mã nguồn');
            $table->string('name', 255)->comment('Tên nguồn');
            $table->string('source_type', 20)->index()->comment('survey/administrative/statistics/enterprise/document/mock');
            $table->string('provider', 255)->nullable()->comment('Cơ quan, đơn vị cung cấp');
            $table->boolean('is_active')->default(true)->comment('Trạng thái sử dụng');
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('data_sources');
    }
};