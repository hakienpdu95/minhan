<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Enums\ConsentPurpose;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\ReportingPeriod;
use App\Services\PaperConsentRecorder;
use App\Shared\Tenancy\TenantContext;
use App\Support\TwinConsent;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Evidence\Models\Evidence;
use Modules\GapAnalysis\Actions\RunGapAnalysisAction;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\Twin\Models\TwinStateNode;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Các tình huống về đồng ý, đơn vị và người thật trong 17 người ở docs/dac-ta-dot-a.md mục 6. */
class CoreTwinConsentTest extends TestCase
{
    use BuildsCoreTwin, DatabaseTransactions;

    public function test_staff_submit_only_where_the_organization_allows_it(): void
    {
        $this->assertSame($this->user('quan-ly-1')->id, Evidence::where('person_id', $this->person('P06')->id)->sole()->submitted_by);
        foreach (['P09', 'P10'] as $key) {
            try {
                $this->upload($this->person($key), $this->user('quan-ly-2'), $this->unit(SeedCoreTwin::AGENCY));
                $this->fail("{$key}: đơn vị chỉ cho chính chủ nộp.");
            } catch (DomainException $e) {
                $this->assertStringContainsString('chính chủ', $e->getMessage());
            }
        }
    }

    public function test_workers_only_get_the_individual_role(): void
    {
        $roles = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')->join('users', 'users.id', '=', 'model_has_roles.model_id')->where('users.email', 'like', 'mau-p%')->pluck('roles.name');
        $this->assertCount(12, $roles); // 11 người có tài khoản, P12 ở hai đơn vị
        $this->assertSame(['individual'], $roles->unique()->values()->all());
        $this->as('P01')->get(route('backend.twin.my'))->assertOk()->assertDontSee('Người mẫu P02');
    }

    public function test_consent_belongs_to_one_organization(): void
    {
        [$node, $other] = [$this->node('P12', 'LOI-01'), $this->node('P12', 'LOI-01', SeedCoreTwin::AGENCY)];
        $this->assertNotNull($node); // dữ liệu còn đó, chỉ không ai ở đơn vị đã rút xem được
        $this->as('quan-ly-1');
        $this->get(route('backend.twin.nodes.show', $node))->assertForbidden();
        $this->get(route('backend.twin.nodes.index'))->assertOk()->assertDontSee('Người mẫu P12')->assertSee('Người mẫu P11');
        $this->get(route('backend.twin.nodes.show', $other))->assertForbidden();

        $this->as('quan-ly-2');
        $this->get(route('backend.twin.nodes.show', $other))->assertOk();
        $this->get(route('backend.twin.nodes.index'))->assertOk()->assertSee('Người mẫu P12');
        $this->get(route('backend.twin.nodes.show', $node))->assertForbidden();
        $this->assertSame([['4.00', 4]], $this->history('P12', 'LOI-01', SeedCoreTwin::AGENCY)); // không lẫn điểm 3 của đơn vị kia

        $this->as('P12')->get(route('backend.twin.nodes.show', $node))->assertOk(); // chính chủ vẫn xem được
    }

    public function test_statistics_consent_opens_nothing_and_withdrawal_stops_new_results(): void
    {
        $person = $this->person('P13');
        $this->assertTrue($person->consents()->active()->where('purpose', ConsentPurpose::LaborStatistics)->exists());
        $this->refusesConsent('chưa đồng ý', fn () => $this->upload($person, $person->user, $this->unit()));
        $this->refusesConsent('chưa đồng ý', fn () => $this->assign('P13', 'T0'));
        $this->refusesConsent('chưa đồng ý', fn () => app(RunGapAnalysisAction::class)->handle($person, RoleProfile::where('organization_id', $this->unit()->id)->firstOrFail()));
        $this->assertSame(0, TwinStateNode::where('person_id', $person->id)->count());

        $this->refusesConsent('đã rút lại', fn () => $this->assign('P14', 'T1'));
        $this->assertCount(1, $this->history('P14', 'LOI-01'));
        $this->as('quan-ly-1');
        $this->get(route('backend.twin.nodes.show', $this->node('P14', 'LOI-01')))->assertForbidden();
        $this->get(route('backend.twin.nodes.index'))->assertDontSee('Người mẫu P14')->assertDontSee('Người mẫu P13');

        // Quản trị hệ thống chỉ thấy trạng thái rút, không có nội dung năng lực.
        TenantContext::flush();
        $this->actingAs($this->demo('admin'))->get(route('backend.consent-status.index', ['search' => 'Người mẫu P14']))->assertOk();
    }

    public function test_each_merged_row_needs_its_own_consent(): void
    {
        $main     = $this->person('P15');
        $old      = Person::where('merged_into_person_id', $main->id)->sole();
        $evidence = Evidence::where('person_id', $old->id)->sole();
        $this->assertTrue(TwinConsent::allows($main->id, $this->unit()->id));
        $this->refusesConsent(TwinConsent::ROW_MISSING . " Mã dòng: {$old->id}.", fn () => $evidence->assertConsent());
        $this->as('quan-ly-1')->get(route('backend.evidences.show', $evidence))->assertForbidden();

        app(PaperConsentRecorder::class)->recordTwin($this->unit(), $this->user('quan-ly-1'), $old, 'T-P15', today());
        $evidence->assertConsent();
        $this->as('quan-ly-1')->get(route('backend.evidences.show', $evidence))->assertOk();

        $period = ReportingPeriod::where('code', 'MOCK-2027')->firstOrFail();
        $this->assertSame(1, LaborProfile::counted(null)->where('period_id', $period->id)->whereIn('person_id', $main->groupIds())->count());
        $this->assertSame(0, LaborProfile::whereIn('person_id', [$this->person('P11')->id, $this->person('P12')->id])->count());
    }

    public function test_real_people_are_refused_even_when_the_request_claims_synthetic(): void
    {
        $person = $this->person('P01');
        $person->forceFill(['is_synthetic' => false])->save();
        $row = fn () => Evidence::create(['person_id' => $person->id, 'organization_id' => $this->unit()->id, 'evidence_source_id' => Evidence::firstOrFail()->evidence_source_id, 'title' => 'T', 'evidence_category' => 'log', 'intake_status' => 'unchecked', 'received_at' => now()])
            ->forceFill(['is_synthetic' => true])->save();
        $count = Evidence::count();
        try {
            $row();
            $this->fail('Người thật phải bị chặn.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('rào chắn', $e->getMessage());
        }
        $this->as('P01')->from('/')->post(route('backend.evidences.store'), ['title' => 'T', 'description' => 'M', 'evidence_category' => 'log', 'source_category' => 'self_declared', 'is_synthetic' => 1,
            'files' => [\Illuminate\Http\UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]);
        $this->assertSame($count, Evidence::count());

        // Đơn vị thật cũng vậy, dù người là giả lập.
        $person->markSynthetic();
        $this->unit()->forceFill(['is_synthetic' => false])->save();
        $this->expectException(DomainException::class);
        $row();
    }
}
