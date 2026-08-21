<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('persons')) {
            return;
        }

        Schema::create('persons', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('full_name');
            $table->string('avatar_url')->nullable();
            $table->boolean('is_independent')->default(true);
            $table->timestamps();
        });

        DB::table('users')->orderBy('id')->chunkById(500, function ($users) {
            $now = now();
            $rows = $users->map(fn ($user) => [
                'id'             => (string) Str::ulid(),
                'user_id'        => $user->id,
                'full_name'      => $user->name,
                'is_independent' => $user->organization_id === null,
                'created_at'     => $now,
                'updated_at'     => $now,
            ])->all();

            if (! empty($rows)) {
                DB::table('persons')->insert($rows);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('persons');
    }
};
