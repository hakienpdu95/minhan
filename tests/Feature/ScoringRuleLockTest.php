<?php

namespace Tests\Feature;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RulesEngine\Database\Seeders\RulesEngineDatabaseSeeder;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;
use Modules\Twin\Actions\VerifySnapshotHashAction;
use Modules\Twin\Models\TwinSnapshot;
use Tests\TestCase;

/** Trọng số đã dùng để chấm thì không sửa đè được, kể cả sửa thẳng trong CSDL. */
class ScoringRuleLockTest extends TestCase
{
    use DatabaseTransactions;

    private function refused(Closure $action): void
    {
        try {
            DB::transaction($action);
        } catch (QueryException $e) {
            $this->assertStringContainsString('Quy tac cham diem', $e->getMessage());

            return;
        }
        $this->fail('CSDL không chặn.');
    }

    private function row(string $id)
    {
        return DB::table('scoring_rule_versions')->where('id', $id);
    }

    private function weights(string $id)
    {
        return DB::table('rule_version_definitions')->where('rule_version_id', $id);
    }

    public function test_used_version_cannot_be_rewritten(): void
    {
        $id      = RulesEngineDatabaseSeeder::assessorsOnlyVersionId();
        $before  = [$this->row($id)->first(), $this->weights($id)->orderBy('id')->get()->all()];
        $this->assertSame(['0.0000', '1.0000', '1.0000'], $this->weights($id)->orderBy('value')->pluck('value')->all());

        $this->refused(fn () => $this->weights($id)->where('variable_code', 'w_self')->update(['value' => 1]));
        $this->refused(fn () => $this->weights($id)->limit(1)->delete());
        $this->refused(fn () => DB::table('rule_version_definitions')->insert(['id' => (string) str()->uuid(), 'rule_version_id' => $id, 'variable_code' => 'w_peer', 'variable_name' => 'T', 'data_type' => 'decimal', 'is_required' => 1, 'value' => 5]));
        foreach ([['rule_template_code' => 'simple_average'], ['version_number' => 'v9'], ['effective_from' => '2020-01-01'], ['status' => 'draft'], ['status' => 'review'], ['deleted_at' => now()]] as $change) {
            $this->refused(fn () => $this->row($id)->update($change));
        }
        $this->refused(fn () => $this->row($id)->delete());
        // Không luồn trọng số từ một bản nháp vào bản đã khóa, hay kéo ra.
        $draft = ScoringRuleVersion::findOrFail($id)->family->versions()->create(['version_number' => 'v1.1', 'rule_template_code' => 'weighted_average', 'status' => 'draft']);
        $draft->definitions()->create(['variable_code' => 'w_peer', 'variable_name' => 'T', 'data_type' => 'decimal', 'is_required' => true, 'value' => 1]);
        $this->refused(fn () => $this->weights($draft->id)->update(['rule_version_id' => $id]));
        $this->refused(fn () => $this->weights($id)->where('variable_code', 'w_self')->update(['rule_version_id' => $draft->id]));
        $this->assertEquals($before, [$this->row($id)->first(), $this->weights($id)->orderBy('id')->get()->all()]);
    }

    public function test_new_version_is_free_until_activated_and_can_only_be_retired_after(): void
    {
        $rule = ScoringRuleFamily::create(['code' => 'T-KHOA', 'name' => 'T'])->versions()->create(['version_number' => 'v1.1', 'rule_template_code' => 'weighted_average', 'status' => 'draft']);
        $item = $rule->definitions()->create(['variable_code' => 'w_self', 'variable_name' => 'T', 'data_type' => 'decimal', 'is_required' => true, 'value' => 1]);
        $item->update(['value' => 2]);
        $rule->update(['status' => 'active', 'effective_from' => today()]);
        $this->refused(fn () => $item->update(['value' => 3]));

        $rule->update(['effective_to' => today()->addYear()]); // định trước ngày hết hiệu lực
        $rule->update(['status' => 'retired', 'effective_to' => today()]);
        $this->refused(fn () => $this->row($rule->id)->update(['status' => 'active']));
        $this->refused(fn () => $this->row($rule->id)->update(['effective_to' => null]));

        $spare = $rule->family->versions()->create(['version_number' => 'v1.2', 'rule_template_code' => 'simple_average', 'status' => 'draft']);
        $spare->forceDelete();
        $this->assertDatabaseMissing('scoring_rule_versions', ['id' => $spare->id]);
    }

    public function test_seeder_is_repeatable_and_activates_last(): void
    {
        $id    = RulesEngineDatabaseSeeder::assessorsOnlyVersionId();
        $state = fn () => [DB::table('scoring_rule_versions')->orderBy('id')->get()->all(), DB::table('rule_version_definitions')->orderBy('id')->get()->all()];
        $first = $state();
        app(RulesEngineDatabaseSeeder::class)->run();
        $this->assertSame($id, RulesEngineDatabaseSeeder::assessorsOnlyVersionId());
        $this->assertEquals($first, $state());

        // CSDL mới: họ quy tắc chưa có thì tạo nháp, nạp đủ ba trọng số, rồi mới kích hoạt.
        DB::table('scoring_rule_families')->where('code', 'RULE-NGUOI-CHAM')->update(['code' => 'T-CU']);
        $fresh = ScoringRuleVersion::findOrFail(RulesEngineDatabaseSeeder::assessorsOnlyVersionId());
        $this->assertNotSame($id, $fresh->id);
        $this->assertTrue($fresh->isInForce());
        $this->assertSame(3, $fresh->definitions()->count());
    }

    public function test_existing_snapshots_still_verify(): void
    {
        $snapshots = TwinSnapshot::with('inputs')->get();
        $this->assertNotEmpty($snapshots);
        $check = app(VerifySnapshotHashAction::class);
        $this->assertSame([], $snapshots->reject(fn ($s) => $check->handle($s))->modelKeys());
    }
}
