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
        if (Schema::hasTable('rule_version_definitions')) {
            return;
        }

        Schema::create('rule_version_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('rule_version_id')->constrained('scoring_rule_versions')->cascadeOnDelete();
            $table->string('variable_code', 20)->comment('VD: w, c, q_i');
            $table->string('variable_name', 255)->comment('VD: Trọng số ánh xạ, Độ tin cậy minh chứng');
            $table->string('data_type', 20)->comment('integer|decimal|boolean');
            $table->boolean('is_required')->default(true);
            $table->decimal('value', 8, 4)->nullable()->comment('Giá trị của biến số');
            $table->timestamps();
            

            // Indexes
            $table->unique(['rule_version_id', 'variable_code']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_version_definitions');
    }
};