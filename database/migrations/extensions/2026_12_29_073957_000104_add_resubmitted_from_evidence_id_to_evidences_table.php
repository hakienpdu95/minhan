<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('evidences', function (Blueprint $table) {
            if (!Schema::hasColumn('evidences', 'resubmitted_from_evidence_id')) {
                $table->foreignUuid('resubmitted_from_evidence_id')->nullable()->constrained('evidences')->nullOnDelete()->comment('Trỏ về minh chứng gốc bị từ chối nếu đây là bản nộp lại');
            }
        });
    }

    public function down(): void
    {
        Schema::table('evidences', function (Blueprint $table) {
            if (Schema::hasColumn('evidences', 'resubmitted_from_evidence_id')) $table->dropForeign(['resubmitted_from_evidence_id']);
            $cols = array_filter(['resubmitted_from_evidence_id'], fn($c) => Schema::hasColumn('evidences', $c));
            if (!empty($cols)) $table->dropColumn(array_values($cols));
        });
    }
};