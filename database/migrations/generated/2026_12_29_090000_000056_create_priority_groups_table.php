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
        if (Schema::hasTable('priority_groups')) {
            return;
        }

        Schema::create('priority_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->unique()->comment('Mã nhóm');
            $table->string('name', 255)->comment('Tên nhóm');
            $table->string('priority_level', 20)->comment('Mức ưu tiên: very_high/high');
            $table->decimal('investment_share', 5, 2)->nullable()->comment('Tỷ trọng định hướng đầu tư (%)');
            $table->string('legal_basis', 255)->comment('Văn bản căn cứ');
            $table->date('effective_from')->comment('Ngày bắt đầu hiệu lực');
            $table->date('effective_to')->nullable()->comment('Ngày hết hiệu lực');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái sử dụng');
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('priority_groups');
    }
};