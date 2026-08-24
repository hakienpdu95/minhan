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
        if (Schema::hasTable('evidence_sources')) {
            return;
        }

        Schema::create('evidence_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('source_category', 30)->comment('self_declared|organization_provided|system_generated');
            $table->foreignUuid('provider_org_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignUuid('provider_person_id')->nullable()->constrained('persons')->nullOnDelete();
            $table->string('external_reference_id', 255)->nullable()->comment('Mã đối soát nếu dữ liệu đẩy qua API từ hệ thống khác');
            $table->timestamps();
            $table->softDeletes();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('evidence_sources');
    }
};