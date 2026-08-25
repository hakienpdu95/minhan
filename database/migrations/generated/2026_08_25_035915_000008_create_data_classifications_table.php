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
        if (Schema::hasTable('data_classifications')) {
            return;
        }

        Schema::create('data_classifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->unique()->index()->comment('Mã phân loại (VD: PUBLIC, SENSITIVE, PERSONAL)');
            $table->string('name', 255)->comment('Tên mức phân loại hiển thị');
            $table->text('description')->nullable()->comment('Mô tả chi tiết và quy định áp dụng cho loại dữ liệu này');
            $table->tinyInteger('risk_level')->default(1)->index()->comment('Mức độ rủi ro (1: Thấp -> 5: Rất cao) phục vụ logic ABAC');
            $table->boolean('requires_consent')->default(false)->comment('Có bắt buộc phải có sự đồng ý (consent) của chủ thể dữ liệu không');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái áp dụng');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->index(['risk_level', 'is_active']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('data_classifications');
    }
};