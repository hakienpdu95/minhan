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
        if (Schema::hasTable('reporting_periods')) {
            return;
        }

        Schema::create('reporting_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('order_column')->nullable()->index()->comment('Thứ tự sắp xếp — Spatie Sortable / ORDER BY');
            $table->string('code', 30)->unique()->comment('Mã kỳ (VD: 2027, 2027-Q1)');
            $table->string('name', 255)->comment('Tên kỳ');
            $table->date('starts_on')->comment('Ngày đầu kỳ');
            $table->date('ends_on')->comment('Ngày cuối kỳ (ngày chốt số liệu)');
            $table->string('status', 20)->default('nhap')->index()->comment('nhap → cho_duyet → da_chot');
            $table->foreignUuid('submitted_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người gửi duyệt');
            $table->timestamp('submitted_at')->nullable()->comment('Thời điểm gửi duyệt');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->restrictOnDelete()->comment('Người duyệt chốt, phải khác người gửi');
            $table->timestamp('locked_at')->nullable()->comment('Thời điểm chốt');
            $table->string('returned_reason', 255)->nullable()->comment('Lý do trả lại gần nhất, xóa khi gửi duyệt lại');
            $table->timestamp('returned_at')->nullable()->comment('Thời điểm trả lại gần nhất');
            $table->timestamps();
            
        });

        
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting_periods');
    }
};