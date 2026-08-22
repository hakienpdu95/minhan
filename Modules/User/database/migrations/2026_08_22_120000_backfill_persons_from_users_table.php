<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $existingUserIds = DB::table('persons')->pluck('user_id')->flip();

        DB::table('users')->orderBy('id')->chunkById(500, function ($users) use ($existingUserIds) {
            $now  = now();
            $rows = $users->filter(fn ($user) => ! isset($existingUserIds[$user->id]))
                ->map(fn ($user) => [
                    'id'             => (string) Str::uuid7(),
                    'user_id'        => $user->id,
                    'full_name'      => $user->name,
                    'is_independent' => $user->organization_id === null,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ])->values()->all();

            if (! empty($rows)) {
                DB::table('persons')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        //
    }
};
