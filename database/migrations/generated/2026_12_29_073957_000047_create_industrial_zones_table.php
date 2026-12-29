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
        if (Schema::hasTable('industrial_zones')) {
            return;
        }

        Schema::create('industrial_zones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->unique()->comment('Mã khu');
            $table->string('name', 255)->comment('Tên khu');
            $table->string('zone_type', 30)->index()->comment('economic_zone/industrial_park/industrial_cluster');
            $table->char('province_code', 2)->comment('Tỉnh quản lý');
            $table->foreign('province_code')->references('province_code')->on('provinces')->restrictOnDelete();
            $table->decimal('area_ha', 12, 2)->nullable()->comment('Diện tích quy hoạch (ha)');
            $table->string('legal_basis', 255)->comment('Quyết định thành lập/quy hoạch');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái sử dụng');
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('industrial_zones');
    }
};