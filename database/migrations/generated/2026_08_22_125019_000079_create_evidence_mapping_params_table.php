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
        if (Schema::hasTable('evidence_mapping_params')) {
            return;
        }

        Schema::create('evidence_mapping_params', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('mapping_id')->constrained('evidence_mappings')->cascadeOnDelete();
            $table->string('rule_variable_code', 20)->comment('Mã biến số — gọi từ rule_version_definitions.variable_code');
            $table->decimal('param_value', 10, 4);
            $table->timestamps();
            

            // Indexes
            $table->unique(['mapping_id', 'rule_variable_code']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_mapping_params');
    }
};