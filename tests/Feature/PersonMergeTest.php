<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Services\PersonMerger;
use App\Services\SupplyDemandReport;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\CompetencyFramework\Models\Competency;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Support\TwinOverview;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Gộp hai dòng của một người và hoàn tác. */
class PersonMergeTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private function merge(Person $source, Person $target): PersonMerge
    {
        return app(PersonMerger::class)->merge($source->fresh(), $target->fresh(), $this->demo('system_admin_or_admin'), 'Trùng người', 'Biên bản 01');
    }

    protected function demo(string $role): \App\Models\User
    {
        return \App\Models\User::where('email', $role === 'system_admin_or_admin' ? 'admin@demo.test' : "{$role}@demo.test")->firstOrFail();
    }

    private function refuses(string $why, callable $action): void
    {
        try {
            $action();
            $this->fail("Phải từ chối: {$why}");
        } catch (DomainException $e) {
            $this->assertStringContainsString($why, $e->getMessage());
        }
    }

    public function test_no_self_reference_no_chain_and_children_are_flattened(): void
    {
        [$a, $b, $c] = [$this->worker(null), $this->worker(null), $this->worker('999911110001')];
        $this->refuses('chính họ', fn () => $this->merge($a, $a));
        $this->merge($a, $b);
        $this->refuses('đã được gộp', fn () => $this->merge($a, $c));
        $this->refuses('đã được gộp', fn () => $this->merge($c, $a));
        $this->merge($b, $c); // a phải trỏ thẳng về c
        $this->assertSame([$c->id, $c->id, null], [$a->fresh()->merged_into_person_id, $b->fresh()->merged_into_person_id, $c->fresh()->merged_into_person_id]);
        $this->assertSame($c->id, $a->fresh()->canonical()->id);
        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], $a->fresh()->groupIds());

        // Lách qua dịch vụ thì CSDL chặn: tự trỏ, trỏ vào dòng đã gộp, dòng đang có người trỏ tới lại trỏ đi nơi khác.
        foreach ([[$c->id, $c->id], [$this->worker(null)->id, $a->id], [$c->id, $this->worker(null)->id]] as [$id, $to]) {
            try {
                DB::table('persons')->where('id', $id)->update(['merged_into_person_id' => $to]);
                $this->fail('CSDL phải chặn');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->refuses('gộp tiếp', fn () => app(PersonMerger::class)->unmerge(PersonMerge::where('source_person_id', $a->id)->sole(), $this->demo('admin'), 'Nhầm'));
    }

    public function test_one_person_is_counted_once_and_closed_duplicates_wait_for_correction(): void
    {
        $period = $this->period();
        [$a, $b] = [$this->worker('999911110012'), $this->worker('999911110002')];
        $others  = array_map(fn ($i) => $this->worker("99991112000{$i}"), range(1, 8));
        foreach ([$a, $b, ...$others] as $person) {
            $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id, 'employment_status' => 'employed']));
        }
        DB::table('person_identifiers')->where('person_id', $a->id)->delete(); // dòng không có số định danh, như người tự đăng ký
        $this->refuses('chưa chốt', fn () => $this->merge($a, $b)); // kỳ đang mở thì xóa bớt một hồ sơ trước
        $this->lockPeriod($period);
        $merge = $this->merge($a, $b);

        $this->assertSame([$period->id], $merge->duplicate_periods);
        $this->assertSame([$merge->id], PersonMerge::awaitingCorrection($period->id)->pluck('id')->all());
        $this->assertSame(9, LaborProfile::counted(null)->where('period_id', $period->id)->count());
        $this->assertSame(10, app(SupplyDemandReport::class)->forPeriod($period, null)['total']); // kỳ đã chốt không tự đổi số

        app(PersonMerger::class)->unmerge($merge, $this->demo('admin'), 'Gộp nhầm');
        $this->assertSame(0, PersonMerge::awaitingCorrection($period->id)->count());
        $this->assertNull($a->fresh()->merged_into_person_id);
        $this->refuses('đã được hoàn tác', fn () => app(PersonMerger::class)->unmerge($merge, $this->demo('admin'), 'Lần hai'));
    }

    public function test_merging_never_widens_consent(): void
    {
        $account = $this->worker(null);
        $worker  = $this->worker('999911110003');
        $before  = DB::table('consents')->orderBy('id')->get()->toJson() . DB::table('consent_scopes')->orderBy('id')->get()->toJson();
        $this->merge($account, $worker);

        $this->assertSame($before, DB::table('consents')->orderBy('id')->get()->toJson() . DB::table('consent_scopes')->orderBy('id')->get()->toJson());
        foreach ([$account, $worker] as $person) {
            $this->assertFalse($person->fresh()->allows(DataCategory::LaborProfile, ConsentPurpose::CompetencyTwin, $this->org()->id));
        }
    }

    public function test_account_membership_and_twin_history_survive_and_can_be_undone(): void
    {
        $node   = TwinStateNode::whereHas('snapshots')->firstOrFail();
        $source = $node->person;
        $userId = $source->user_id;
        $target = $this->worker('999911110004');
        // Dòng chính có Bản sao số ở một bộ chuẩn khác.
        $row   = (array) DB::table('twin_snapshots')->where('state_node_id', $node->id)->orderBy('version_number')->first();
        $other = TwinStateNode::create(['person_id' => $target->id, 'organization_id' => $node->organization_id, 'competency_id' => Competency::where('id', '!=', $node->competency_id)->value('id'), 'status' => $node->status]);
        DB::table('twin_snapshots')->insert(['id' => $new = (string) Str::uuid(), 'state_node_id' => $other->id, 'predecessor_snapshot_id' => null] + $row);
        $twins = fn () => DB::table('twin_snapshots')->orderBy('id')->get()->toJson() . DB::table('twin_state_nodes')->orderBy('id')->get(['id', 'person_id', 'current_snapshot_id'])->toJson();
        $before = $twins();
        $memberships = $source->memberships()->activeNow()->pluck('id')->all();
        \Modules\Evidence\Models\Evidence::where('person_id', $source->id)->get()->each(fn ($e) => DB::table('evidence_verifications')->where('evidence_id', $e->id)->where('verification_status', 'pending')->update(['verification_status' => 'verified']));
        DB::table('appraisal_forms')->whereIn('status', ['draft', 'submitted'])->update(['status' => 'voided']);
        \Modules\Evidence\Models\Evidence::where('person_id', $source->id)->whereDoesntHave('verification')->get()->each->delete();

        $merge = $this->merge($source, $target);
        $this->assertSame($before, $twins());
        $this->assertSame([null, $userId], [$source->fresh()->user_id, $target->fresh()->user_id]);
        $this->assertSame($memberships, $target->fresh()->memberships()->activeNow()->pluck('id')->all());
        // Đọc từ dòng nào cũng thấy đủ lịch sử của cả hai.
        foreach ([$source->id, $target->id] as $id) {
            $person = TwinOverview::people(TwinStateNode::whereIn('twin_state_nodes.person_id', Person::groupOf($id))->official())->sole();
            $this->assertSame($target->id, $person->id);
            $this->assertEqualsCanonicalizing([$node->id, $other->id], $person->items->pluck('nodeId')->filter()->values()->all());
        }
        $user = \App\Models\User::findOrFail($userId);
        $this->assertTrue($user->person->owns($source->id));
        $this->assertSame(2, TwinStateNode::whereIn('person_id', Person::groupOf($target->id))->official()->count());

        app(PersonMerger::class)->unmerge($merge, $this->demo('admin'), 'Gộp nhầm');
        $this->assertSame([$userId, null], [$source->fresh()->user_id, $target->fresh()->user_id]);
        $this->assertSame($memberships, $source->fresh()->memberships()->activeNow()->pluck('id')->all());
        $this->assertSame($before, $twins());
    }

    public function test_same_standard_in_both_rows_uses_the_main_row(): void
    {
        $competency = Competency::firstOrFail();
        [$a, $b] = [$this->worker(null), $this->worker('999911110005')];
        [$child, $main] = array_map(fn ($p) => TwinStateNode::create(['person_id' => $p->id, 'organization_id' => $this->org()->id, 'competency_id' => $competency->id, 'status' => TwinStateNode::firstOrFail()->status]), [$a, $b]);
        $this->merge($a, $b);
        $this->assertSame([$main->id], TwinStateNode::whereIn('person_id', Person::groupOf($a->id))->official()->pluck('id')->all());
        // Chuỗi của dòng phụ không còn chính thức nhưng chính chủ vẫn mở được.
        $b->fresh()->forceFill(['user_id' => $user = $this->demo('individual')->id])->saveQuietly();
        Person::where('user_id', $user)->whereKeyNot($b->id)->update(['user_id' => null]);
        $this->actingAs(\App\Models\User::findOrFail($user))->get(route('backend.twin.my'))->assertOk()->assertViewHas('old', fn ($old) => $old->pluck('id')->all() === [$child->id]);
    }

    public function test_refuses_two_accounts_two_identities_and_changed_account_on_undo(): void
    {
        [$a, $b] = [$this->worker('999911110006'), $this->worker('999911110007')];
        $this->refuses('hai người', fn () => $this->merge($a, $b));
        $plain = $this->worker(null);
        $this->refuses('phải là dòng chính', fn () => $this->merge($a, $plain));

        $plain->update(['user_id' => $this->account('individual')->id]);
        $a->update(['user_id' => $this->account('individual')->id]);
        $this->refuses('đều có tài khoản', fn () => $this->merge($plain, $a));

        $a->update(['user_id' => null]);
        $merge = $this->merge($plain, $a);
        $a->fresh()->update(['user_id' => $this->account('individual')->id]);
        $this->refuses('Tài khoản của dòng chính đã thay đổi', fn () => app(PersonMerger::class)->unmerge($merge, $this->demo('admin'), 'Nhầm'));
    }

    public function test_deleting_an_account_only_detaches_the_person(): void
    {
        $user   = $this->account('individual');
        $person = $this->worker('999911110008');
        $person->update(['user_id' => $user->id]);
        DB::table('users')->where('id', $user->id)->delete();
        $this->assertSame([null, 'Người Thử'], [$person->fresh()->user_id, $person->fresh()->full_name]);
        $this->assertSame(1, $person->identifiers()->count());
    }
}
