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
        if (Schema::hasTable('proficiency_levels')) {
            return;
        }

        Schema::create('proficiency_levels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('competency_id')->constrained('competencies')->cascadeOnDelete();
            $table->unsignedTinyInteger('level_value')->comment('0=Chua du du lieu (KHONG phai gia tri toan hoc 0), 1-5=M1-M5');
            $table->string('level_code', 10)->comment('Mã mức (VD: M1, M3, M5)');
            $table->text('general_behavior');
            $table->text('autonomy_responsibility');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['competency_id', 'level_value']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('proficiency_levels');
    }
};