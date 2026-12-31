<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** HPI14 cần biết một người có đạt mọi năng lực bắt buộc hay không; bảng theo từng năng lực không trả lời được. Bản chốt trước đó để trống. */
return new class extends Migration
{
    private const COLUMNS = ['people_assessed', 'people_meeting_min'];

    public function up(): void
    {
        if (! Schema::hasColumn('gap_summaries', 'people_assessed')) {
            Schema::table('gap_summaries', function (Blueprint $table) {
                $table->unsignedInteger('people_assessed')->nullable()->comment('Số người có kết quả dùng được ở mọi năng lực bắt buộc');
                $table->unsignedInteger('people_meeting_min')->nullable()->comment('Trong đó, số người đạt mức tối thiểu ở mọi năng lực bắt buộc');
            });
        }
        DB::statement('ALTER TABLE gap_summaries DROP CONSTRAINT IF EXISTS gap_summaries_meeting_min');
        DB::statement('ALTER TABLE gap_summaries ADD CONSTRAINT gap_summaries_meeting_min CHECK ((people_assessed IS NULL) = (people_meeting_min IS NULL)
            AND (people_assessed IS NULL OR (people_meeting_min <= people_assessed AND people_assessed <= people_count)))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE gap_summaries DROP CONSTRAINT IF EXISTS gap_summaries_meeting_min');
        Schema::table('gap_summaries', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
