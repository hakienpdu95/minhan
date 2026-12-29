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
        if (Schema::hasTable('reporting_period_snapshots')) {
            return;
        }

        Schema::create('reporting_period_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('period_id')->constrained('reporting_periods')->restrictOnDelete()->comment('Kỳ đã chốt');
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete()->comment('Phạm vi (null = toàn tỉnh)');
            $table->string('scope_key', 36)->comment('province hoặc id tổ chức — để chặn trùng cả khi organization_id null');
            $table->unsignedTinyInteger('min_cell_size')->comment('Ngưỡng ẩn nhóm nhỏ đã áp dụng');
            $table->timestamps();
            

            // Indexes
            $table->unique(['period_id', 'scope_key']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_period_snapshots');
    }
};