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
        if (Schema::hasTable('reporting_period_snapshot_values')) {
            return;
        }

        Schema::create('reporting_period_snapshot_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('snapshot_id')->constrained('reporting_period_snapshots')->restrictOnDelete();
            $table->string('dimension', 20)->comment('summary/status/formality/jobs/wards');
            $table->string('item_key', 64)->comment('Mã nhóm nghề, mã nghề, mã xã, UUID năng lực hoặc tên trạng thái');
            $table->string('item_name', 255)->nullable()->comment('Tên tại thời điểm chốt');
            $table->string('metric', 20)->comment('count/employed/unemployed/demand');
            $table->unsignedInteger('value')->nullable()->comment('null = đã ẩn để không lộ danh tính');
            $table->timestamps();
            

            // Indexes
            $table->unique(['snapshot_id', 'dimension', 'item_key', 'metric'], 'period_snapshot_values_unique');
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_period_snapshot_values');
    }
};