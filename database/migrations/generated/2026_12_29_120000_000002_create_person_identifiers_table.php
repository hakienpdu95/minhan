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
        if (Schema::hasTable('person_identifiers')) {
            return;
        }

        Schema::create('person_identifiers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->foreignUuid('person_id')->constrained('persons')->cascadeOnDelete();
            $table->string('type', 20)->default('national_id')->comment('Loại định danh: national_id (12 số)');
            $table->text('value_encrypted')->comment('Giá trị đã mã hóa bằng APP_KEY');
            $table->char('value_hash', 64)->unique()->comment('HMAC-SHA256 có khóa riêng, dùng chặn trùng người');
            $table->boolean('is_synthetic')->comment('Dữ liệu giả lập — hệ thống tự xác định từ giá trị');
            $table->timestamp('verified_at')->nullable()->comment('Thời điểm xác minh');
            $table->timestamps();
            

            // Indexes
            $table->unique(['person_id', 'type']);
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('person_identifiers');
    }
};