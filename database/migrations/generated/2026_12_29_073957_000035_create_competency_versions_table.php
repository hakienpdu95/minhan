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
        if (Schema::hasTable('competency_versions')) {
            return;
        }

        Schema::create('competency_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('competency_id');
            $table->string('version_number', 20);
            $table->string('name');
            $table->text('definition');
            $table->text('scope_and_exclusion')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('effective_from')->nullable();
            $table->dateTime('effective_to')->nullable();
            $table->text('lead_agencies')->nullable()->comment('Chủ thể kiến tạo');
            $table->text('target_audience')->nullable()->comment('Đối tượng áp dụng');
            $table->text('assessment_basis')->nullable()->comment('Chuẩn đánh giá');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['competency_id', 'version_number']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('competency_versions');
    }
};