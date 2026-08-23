<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Ánh xạ domain_id -> framework_id gốc, trích từ backup trước khi migration
     * 2026_08_24_190000 gỡ cột competency_domains.framework_id.
     */
    private const DOMAIN_TO_FRAMEWORK = [
        '01a02a03-8da0-70be-8a6d-282ec7aa079f' => '01a02a03-8d99-73e8-9428-7f9f207ce0d7',
        '01a02c90-4a6e-732a-866b-2b734162608d' => '01a02c90-4a6b-7291-b29f-b3c128e01a9d',
    ];

    public function up(): void
    {
        $now = now();

        $competencies = DB::table('competencies')->get(['id', 'domain_id']);
        $versionByCompetency = DB::table('competency_versions')
            ->where('version_number', '1.0')
            ->pluck('id', 'competency_id');

        foreach ($competencies as $competency) {
            $frameworkId = self::DOMAIN_TO_FRAMEWORK[$competency->domain_id] ?? null;
            $versionId = $versionByCompetency[$competency->id] ?? null;

            if ($frameworkId === null || $versionId === null) {
                continue;
            }

            DB::table('framework_competencies')->insert([
                'id'                    => (string) Str::uuid7(),
                'framework_version_id'  => $frameworkId,
                'competency_version_id' => $versionId,
                'is_mandatory'          => true,
                'created_at'            => $now,
                'updated_at'            => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('framework_competencies')->truncate();
    }
};
