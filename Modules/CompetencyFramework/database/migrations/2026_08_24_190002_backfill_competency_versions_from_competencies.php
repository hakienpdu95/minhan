<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('competencies')->get() as $competency) {
            DB::table('competency_versions')->insert([
                'id'                  => (string) Str::uuid7(),
                'competency_id'       => $competency->id,
                'version_number'      => '1.0',
                'name'                => $competency->name,
                'definition'          => $competency->definition,
                'scope_and_exclusion' => $competency->scope_and_exclusion,
                'status'              => 'active',
                'effective_from'      => $competency->created_at ?? $now,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('competency_versions')->truncate();
    }
};
