<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityLogStatsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_stats_group_by_module_or_log_name(): void
    {
        $user = User::where('email', 'admin@demo.test')->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $stats = $this->actingAs($user)->getJson('/backend/api/activity-logs/stats?days=90')->assertOk()->json();

        $expected = DB::table('activity_log')->where(fn ($q) => $q->where('organization_id', $user->organization_id)->orWhereNull('organization_id'))->where('created_at', '>=', now()->subDays(90))
            ->get(['module', 'log_name'])->countBy(fn ($row) => $row->module ?: $row->log_name)->sortDesc();
        $this->assertNotEmpty($stats['by_module']);
        $this->assertSame($expected->take(10)->values()->all(), array_map(intval(...), array_column($stats['by_module'], 'count')));
        foreach ($stats['by_module'] as $row) {
            $this->assertSame($expected[$row['display_module']], (int) $row['count']);
        }
    }
}
