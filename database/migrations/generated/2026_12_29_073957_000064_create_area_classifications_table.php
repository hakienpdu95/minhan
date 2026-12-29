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
        if (Schema::hasTable('area_classifications')) {
            return;
        }

        Schema::create('area_classifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->char('ward_code', 5)->comment('Xã/phường được phân loại');
            $table->foreign('ward_code')->references('ward_code')->on('wards')->restrictOnDelete();
            $table->string('type', 30)->comment('Loại phân loại — App\\Enums\\AreaClassificationType');
            $table->string('value', 50)->comment('Giá trị (VD: I, II, III với xã khu vực)');
            $table->string('legal_basis', 255)->comment('Văn bản căn cứ');
            $table->date('effective_from')->comment('Ngày bắt đầu hiệu lực');
            $table->date('effective_to')->nullable()->comment('Ngày hết hiệu lực (null = chưa xác định)');
            $table->timestamps();
            

            // Indexes
            $table->unique(['ward_code', 'type', 'effective_from']);
            $table->index(['type', 'value', 'effective_from']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('area_classifications');
    }
};