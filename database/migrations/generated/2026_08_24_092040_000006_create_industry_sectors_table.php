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
        if (Schema::hasTable('industry_sectors')) {
            return;
        }

        Schema::create('industry_sectors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->unique()->index()->comment('Mã ngành (VD: A, 01, 011...)');
            $table->string('name', 255)->comment('Tên ngành kinh tế');
            $table->tinyInteger('level')->index()->comment('Cấp độ phân loại (1 đến 5)');
            $table->foreignUuid('parent_id')->nullable()->constrained('industry_sectors')->nullOnDelete()->comment('Tham chiếu đến ID của ngành cha');
            $table->boolean('is_active')->default(true)->index()->comment('Trạng thái');
            $table->timestamps();
            

            // Indexes
            $table->index(['level', 'parent_id']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_sectors');
    }
};