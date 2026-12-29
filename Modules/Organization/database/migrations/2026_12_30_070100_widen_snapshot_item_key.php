<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Khóa dòng của bảng năng lực là UUID, dài hơn 20 ký tự. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reporting_period_snapshot_values', function (Blueprint $table) {
            $table->string('item_key', 64)->comment('Mã nhóm nghề, mã nghề, mã xã, UUID năng lực hoặc tên trạng thái')->change();
        });
    }

    public function down(): void
    {
        // Không thu hẹp lại: số của kỳ đã chốt có thể đang dùng khóa dài, cắt đi là mất số liệu.
    }
};
