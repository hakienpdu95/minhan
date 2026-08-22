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
        if (Schema::hasColumn('organizations', 'settings')) {
            DB::table('organizations')
                ->whereNotNull('settings')
                ->select('id', 'settings')
                ->orderBy('id')
                ->chunkById(200, function ($orgs) {
                    $now = now();

                    foreach ($orgs as $org) {
                        $decoded = json_decode($org->settings, true);

                        if (! is_array($decoded)) {
                            continue;
                        }

                        foreach ($decoded as $key => $value) {
                            if (is_array($value)) {
                                $type = 'json';
                                $stored = json_encode($value);
                            } elseif (is_bool($value)) {
                                $type = 'boolean';
                                $stored = $value ? '1' : '0';
                            } else {
                                $type = 'string';
                                $stored = (string) $value;
                            }

                            $query = DB::table('organization_settings')
                                ->where('organization_id', $org->id)
                                ->where('key', $key);

                            if ($query->exists()) {
                                $query->update(['value' => $stored, 'type' => $type, 'updated_at' => $now]);
                            } else {
                                DB::table('organization_settings')->insert([
                                    'id'              => (string) Str::uuid7(),
                                    'organization_id' => $org->id,
                                    'key'             => $key,
                                    'value'           => $stored,
                                    'type'            => $type,
                                    'created_at'      => $now,
                                    'updated_at'      => $now,
                                ]);
                            }
                        }
                    }
                });
        }

        Schema::table('organizations', function (Blueprint $table) {
            if (Schema::hasColumn('organizations', 'settings')) {
                $table->dropColumn('settings');
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'settings')) {
                $table->json('settings')->nullable();
            }
        });
    }
};
