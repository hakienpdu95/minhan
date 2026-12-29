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
        if (Schema::hasTable('competencies')) {
            return;
        }

        Schema::create('competencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('domain_id')->constrained('competency_domains')->cascadeOnDelete();
            $table->foreignUuid('owner_org_id')->nullable();
            $table->string('code', 50)->comment('Mã năng lực (VD: WSE-01, AIW-02)');
            $table->string('name', 255)->comment('Tên năng lực');
            $table->text('definition')->comment('Định nghĩa chi tiết');
            $table->text('scope_and_exclusion')->nullable()->comment('Phạm vi và loại trừ');
            $table->timestamps();
            $table->softDeletes();
            

            // Indexes
            $table->unique(['domain_id', 'code']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('competencies');
    }
};