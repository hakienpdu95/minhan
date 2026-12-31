<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Mô tả này chép cả câu mô tả tiêu chí (cột TEXT), nên 255 ký tự không đủ và làm hỏng cả lần phân tích. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE gap_missing_requirements MODIFY description TEXT NOT NULL');
    }

    public function down(): void
    {
        DB::statement('UPDATE gap_missing_requirements SET description = LEFT(description, 255) WHERE CHAR_LENGTH(description) > 255');
        DB::statement('ALTER TABLE gap_missing_requirements MODIFY description VARCHAR(255) NOT NULL');
    }
};
