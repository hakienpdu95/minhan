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
        if (Schema::hasTable('competency_frameworks')) {
            return;
        }

        Schema::create('competency_frameworks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 50)->comment('Mã khung (VD: TCF-01) — không unique đơn lẻ, unique cùng version');
            $table->string('name', 255)->comment('Tên khung');
            $table->string('version', 20)->comment('Phiên bản (VD: v1.0)');
            $table->string('status', 20)->default('draft')->comment('draft|in_review|active|retired');
            $table->foreignUuid('scoring_rule_version_id')->nullable()->constrained('scoring_rule_versions')->restrictOnDelete()->comment('Quy tắc chấm điểm của khung');
            $table->dateTime('effective_from')->nullable()->comment('Thời điểm bắt đầu áp dụng');
            $table->dateTime('effective_to')->nullable()->comment('Thời điểm kết thúc hiệu lực');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['code', 'version']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('competency_frameworks');
    }
};