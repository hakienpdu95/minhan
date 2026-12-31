<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Đợt đánh giá lại sau đào tạo: gắn với đơn đặt hàng, và mỗi phân công chỉ chấm các năng lực người đó đã học. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('appraisal_cycles', 'training_order_id')) {
            Schema::table('appraisal_cycles', function (Blueprint $table) {
                $table->foreignUuid('training_order_id')->nullable()->comment('Đơn đào tạo mà đợt này đánh giá lại')->constrained('training_orders')->restrictOnDelete();
            });
        }
        if (! Schema::hasTable('appraisal_assignment_competencies')) {
            Schema::create('appraisal_assignment_competencies', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
                $table->foreignUuid('assignment_id')->comment('Không có dòng nào nghĩa là chấm mọi năng lực của vị trí')->constrained('appraisal_assignments')->cascadeOnDelete();
                $table->foreignUuid('competency_id')->constrained('competencies')->restrictOnDelete();
                $table->timestamps();
                $table->unique(['assignment_id', 'competency_id'], 'appraisal_assignment_competencies_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('appraisal_assignment_competencies');
        Schema::table('appraisal_cycles', function (Blueprint $table) {
            $table->dropForeign(['training_order_id']);
            $table->dropColumn('training_order_id');
        });
    }
};
