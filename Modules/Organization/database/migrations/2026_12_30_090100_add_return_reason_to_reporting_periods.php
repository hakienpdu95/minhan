<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lý do trả lại kỳ, để người gửi duyệt đọc được. Trước đây chỉ nằm trong nhật ký. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reporting_periods', 'returned_reason')) {
            return;
        }
        Schema::table('reporting_periods', function (Blueprint $table) {
            $table->string('returned_reason', 255)->nullable()->comment('Lý do trả lại gần nhất, xóa khi gửi duyệt lại');
            $table->timestamp('returned_at')->nullable()->comment('Thời điểm trả lại gần nhất');
        });
    }

    public function down(): void
    {
        Schema::table('reporting_periods', fn (Blueprint $table) => $table->dropColumn(['returned_reason', 'returned_at']));
    }
};
