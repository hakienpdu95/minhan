<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS01-FR-STR-004 (GAP_ANALYSIS_v1.0.md §3.3 STR-02): Branch thiếu effective_from/to
 * mà Department đã có — khác ý nghĩa với opened_at/closed_at (ngày mở/đóng chi nhánh
 * vật lý) — effective_from/to dùng cho thay đổi CẤU TRÚC (đổi parent/loại/...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (!Schema::hasColumn('branches', 'effective_from')) {
                $table->date('effective_from')->nullable()->after('closed_at');
            }
            if (!Schema::hasColumn('branches', 'effective_to')) {
                $table->date('effective_to')->nullable()->after('effective_from');
            }
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $cols = array_filter(['effective_from', 'effective_to'], fn ($c) => Schema::hasColumn('branches', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};
