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
        if (Schema::hasTable('competency_domains')) {
            return;
        }

        Schema::create('competency_domains', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('framework_id')->constrained('competency_frameworks')->cascadeOnDelete();
            $table->string('code', 50)->comment('Mã miền (VD: WSE, COL, DAT, DIG, AIW, SET)');
            $table->string('name', 255)->comment('Tên miền');
            $table->string('focus_area', 255)->nullable()->comment('Trọng tâm của miền');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['framework_id', 'code']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('competency_domains');
    }
};