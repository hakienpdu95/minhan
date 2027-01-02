<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Models\User;
use App\Support\TwinConsent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Appraisal\Actions\DestroyAppraisalAssignmentAction;
use Modules\Appraisal\Actions\VoidAppraisalFormAction;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Organization\Models\OrganizationSetting;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Màn hình nộp minh chứng và tạo đợt đánh giá: nói đúng việc cần làm, chặn sớm việc không làm được. */
class SubmissionAndCycleFormsTest extends TestCase
{
    use BuildsCoreTwin;

    private function submit(array $input = []): TestResponse
    {
        Storage::fake('local');
        Queue::fake();

        return $this->post(route('backend.evidences.store'), $input + [
            'title' => 'Bảng kiểm kê thử', 'description' => 'Tự kiểm kê và đối chiếu số liệu.', 'evidence_category' => 'product', 'source_category' => 'self_declared', 'organization_id' => $this->unit()->id,
            'files' => [UploadedFile::fake()->createWithContent('kiem-ke.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n")],
        ]);
    }

    public function test_form_lists_the_competencies_of_the_position_with_suggestions(): void
    {
        $page  = $this->as('P01')->get(route('backend.evidences.create'))->assertOk()->assertSee('Chứng minh cho năng lực nào')->assertDontSee('Hệ thống sinh ra');
        $guide = $page->viewData('guide');
        $this->assertSame(['|' . $this->unit()->id], array_keys($guide['targets']));

        $criteria = collect($guide['profiles'])->sole()['competencies'];
        $this->assertNotEmpty($criteria);
        $this->assertNotEmpty(collect($criteria)->flatMap(fn ($c) => $c['criteria'])->flatMap(fn ($c) => $c['suggestions']));
    }

    public function test_missing_consent_is_reported_before_the_form(): void
    {
        $this->as('P13')->get(route('backend.evidences.create'))->assertOk()->assertSee('chưa có đồng ý của bạn')->assertDontSee('evidence-files');
    }

    public function test_staff_only_pick_people_who_consented(): void
    {
        OrganizationSetting::updateOrCreate(['organization_id' => $this->unit()->id, 'key' => 'evidence.submission_policy'], ['value' => 'staff']);
        $page    = $this->as('quan-ly-1')->get(route('backend.evidences.create'))->assertOk()->assertSee('Nộp cho ai')->assertSee('(chưa đồng ý)');
        $allowed = $page->viewData('ownersWithConsent');
        $this->assertContains($this->person('P05')->id, $allowed);
        $this->assertNotContains($this->person('P13')->id, $allowed);
        $this->assertArrayHasKey("{$this->person('P05')->id}|{$this->unit()->id}", $page->viewData('guide')['targets']);
    }

    public function test_chosen_competency_becomes_a_proposal_the_owner_can_remove(): void
    {
        $guide     = $this->as('P01')->get(route('backend.evidences.create'))->viewData('guide');
        $criterion = collect($guide['profiles'])->sole()['competencies'][0]['criteria'][0]['id'];
        $this->submit(['criterion_id' => $criterion])->assertSessionHasNoErrors()->assertRedirect(route('backend.evidences.index'));

        $evidence = Evidence::where('title', 'Bảng kiểm kê thử')->sole();
        $mapping  = $evidence->criterionMappings()->sole();
        $this->assertSame([$criterion, EvidenceCriterionMappingStatus::Draft], [$mapping->criterion_id, $mapping->status]);

        $this->get(route('backend.evidences.show', $evidence))->assertSee('Gỡ');
        $this->delete(route('backend.criterion-mappings.destroy', $mapping))->assertSessionHasNoErrors();
        $this->assertSame(0, $evidence->criterionMappings()->count());
    }

    public function test_bad_input_is_refused_and_nothing_is_stored(): void
    {
        $data = collect($this->as('P03')->get(route('backend.evidences.create'))->viewData('guide')['profiles'])->sole()['competencies'];
        $kho  = collect($this->as('P01')->get(route('backend.evidences.create'))->viewData('guide')['profiles'])->sole()['competencies'];
        $ids  = fn (array $list) => collect($list)->flatMap(fn ($c) => array_column($c['criteria'], 'id'));
        $foreign = $ids($data)->diff($ids($kho))->first();
        $this->assertNotNull($foreign);

        $this->submit(['criterion_id' => $foreign])->assertSessionHasErrors('error');
        $this->submit(['description' => ''])->assertSessionHasErrors('description');
        $this->submit(['source_category' => 'system_generated'])->assertSessionHasErrors('source_category');
        $this->submit(['files' => [UploadedFile::fake()->create('a.zip', 10, 'application/zip')]])->assertSessionHasErrors('files.0');
        $this->assertSame(0, Evidence::where('title', 'Bảng kiểm kê thử')->count());
    }

    public function test_cycle_form_says_who_can_be_assessed(): void
    {
        $row = $this->as('quan-ly-1')->get(route('backend.appraisal-cycles.create'))->assertOk()->assertSee('đủ điều kiện để phân công')->viewData('readiness');
        $this->assertSame([$this->unit()->id], array_keys($row));
        $row = $row[$this->unit()->id];
        $this->assertSame($row['people'], $row['ready'] + $row['without_profile'] + $row['without_consent']);
        $this->assertGreaterThan(0, $row['ready']);
        $this->assertGreaterThan(0, $row['without_profile']); // quản lý, chuyên gia không giữ vị trí nào
        $this->assertGreaterThan(0, $row['without_consent']); // P13, P14

        $ready = collect(['P01', 'P02', 'P03', 'P13'])->filter(fn ($k) => TwinConsent::allows($this->person($k)->id, $this->unit()->id));
        $this->assertSame(['P01', 'P02', 'P03'], $ready->values()->all());
    }

    public function test_cycle_cannot_end_before_it_starts(): void
    {
        $this->as('quan-ly-1')->post(route('backend.appraisal-cycles.store'), ['name' => 'Ngược ngày', 'start_date' => '2027-02-01', 'end_date' => '2027-01-01'])->assertSessionHasErrors('end_date');
        $this->assertSame(0, AppraisalCycle::where('name', 'Ngược ngày')->count());
        $this->post(route('backend.appraisal-cycles.store'), ['name' => 'Một ngày', 'start_date' => '2027-02-01', 'end_date' => '2027-02-01'])->assertSessionHasNoErrors();
    }

    public function test_cycle_status_follows_the_work(): void
    {
        $this->as('quan-ly-1')->post(route('backend.appraisal-cycles.store'), ['name' => 'Đợt mẫu T9', 'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString()])->assertSessionHasNoErrors();
        $cycle  = AppraisalCycle::where('name', 'Đợt mẫu T9')->sole();
        $status = fn () => $cycle->fresh()->status;
        $this->assertSame(AppraisalCycleStatus::Planning, $status());

        [$first, $second] = [$this->assign('P01', 'T9'), $this->assign('P02', 'T9')];
        $this->assertSame(AppraisalCycleStatus::Active, $status());

        $first->form->update(['status' => AppraisalFormStatus::Completed]);
        app(DestroyAppraisalAssignmentAction::class)->handle($second);
        $this->assertSame(AppraisalCycleStatus::Completed, $status());

        $first->form->update(['status' => AppraisalFormStatus::Draft]);
        app(VoidAppraisalFormAction::class)->handle($first->form);
        $this->assertSame(AppraisalCycleStatus::Active, $status()); // phiếu duy nhất đã hủy: chưa có kết quả nào, không báo hoàn thành
    }

    public function test_removed_features_are_gone(): void
    {
        $this->as('P01');
        foreach (['/auth/me', '/dashboard/api/dashboard/charts/headcount', '/api/v1/media/upload', '/api/v1/media/jodit-upload'] as $url) {
            $this->get($url)->assertNotFound();
        }
        foreach (['media', 'jodit_drafts', 'filepond_drafts'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->as('quan-ly-1')->get(route('backend.dashboard'))->assertOk()->assertDontSee('chart-headcount');
        $this->unit()->forceFill(['description' => '<script>alert(1)</script>'])->save();
        $this->actingAs(User::where('email', 'super-admin@system.local')->firstOrFail());
        $this->get(route('backend.organizations.show', $this->unit()))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
        $this->get(route('backend.organizations.edit', $this->unit()))->assertOk()->assertSee('name="description"', false);
    }
}
