<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AssessmentFlow;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Evidence\Models\Evidence;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Tests\BuildsUpskilling;
use Tests\TestCase;

/** Thanh quy trình đánh giá và phát triển: mỗi vai trò thấy việc của mình, bước của người khác ghi rõ ai làm. */
class AssessmentFlowTest extends TestCase
{
    use BuildsUpskilling;
    use DatabaseTransactions;

    /** @return array<string, array{0: bool, 1: ?string, 2: bool}> tên bước => vào được, ghi chú, còn việc */
    private function steps(string $key): array
    {
        config(['navigation.show_phase_two' => true]);
        $user = $this->user($key);
        $this->as($key);
        setPermissionsTeamId($user->organization_id);

        return collect(app(AssessmentFlow::class)->steps($user))->mapWithKeys(fn ($step) => [$step['label'] => [$step['url'] !== null, $step['hint'], $step['todo']]])->all();
    }

    public function test_manager_sees_what_is_left_at_each_step(): void
    {
        $steps = $this->steps('quan-ly-1');
        $this->assertSame([true, 'Không có gì chờ', false], $steps['Xác minh']); // tài khoản mẫu này kiêm chuyên gia
        $this->assertSame([true, $steps['Đồng ý'][1], true], $steps['Đồng ý']); // quản lý ghi được phiếu
        $this->assertMatchesRegularExpression('/^\d+ người chưa đồng ý$/', $steps['Đồng ý'][1]); // P13, P14
        $this->assertSame([true, '1 vị trí đã chốt', false], $steps['Tổng hợp khoảng cách']);
        $this->assertSame([true, '2 đơn đang mở', false], $steps['Đặt đào tạo']);
        $this->assertStringContainsString('người cần chấm lại', $steps['Bản sao số'][1]); // minh chứng của P16 bị thu hồi

        // Bản nháp chờ chốt, đợt mới chưa giao việc.
        app(GapSummaryBuilder::class)->draft($this->unit()->id, $this->position('LOI-VT-02')->id, $this->user('quan-ly-1'));
        $this->assertSame([true, '1 bản chờ chốt', true], $this->steps('quan-ly-1')['Tổng hợp khoảng cách']);

        $form = $this->assign('P05', 'T1', 'expert')->form;
        $this->assertStringStartsWith('1 phiếu', $this->steps('quan-ly-1')['Chấm phiếu'][1]);
        DB::table('appraisal_forms')->where('id', $form->id)->update(['status' => 'submitted']);
        $this->assertSame([true, '1 phiếu chờ chốt', true], $this->steps('quan-ly-1')['Đợt đánh giá']);
        $this->assertSame([true, 'Không có phiếu chờ', false], $this->steps('quan-ly-1')['Chấm phiếu']);
    }

    public function test_others_see_their_own_work_and_who_does_the_rest(): void
    {
        $mine = Evidence::where('person_id', $this->person('P01')->id)->where('organization_id', $this->unit()->id)->firstOrFail();
        DB::table('evidence_verifications')->where('evidence_id', $mine->id)->update(['verification_status' => 'pending']);
        $this->assertSame([true, '1 chờ xác minh', true], $this->steps('chuyen-gia')['Xác minh']);
        DB::table('evidences')->where('id', $mine->id)->update(['submitted_by' => $this->user('chuyen-gia')->id]);
        $this->assertSame([true, 'Không có gì chờ', false], $this->steps('chuyen-gia')['Xác minh']); // mình nộp thay thì người khác xác minh
        DB::table('evidence_verifications')->where('evidence_id', $mine->id)->update(['verification_status' => 'rejected']);
        $this->assertSame([true, '1 cần nộp lại', true], $this->steps('P01')['Nộp minh chứng']);

        $worker = $this->steps('P01');
        $this->assertSame([true, 'Đã đồng ý', false], $worker['Đồng ý']);
        $this->assertTrue($worker['Nộp minh chứng'][0]);
        $this->assertSame([false, null, false], $worker['Xác minh']);
        $this->assertSame([false, null, false], $worker['Tổng hợp khoảng cách']);
        $this->assertSame([true, 'Bạn chưa đồng ý', true], $this->steps('P13')['Đồng ý']);

        $admin = User::where('email', 'super-admin@system.local')->firstOrFail();
        TenantContext::flush();
        $this->actingAs($admin);
        $this->assertSame([null], collect(app(AssessmentFlow::class)->steps($admin))->pluck('hint')->unique()->all()); // không lộ số khi chưa nêu lý do
    }

    public function test_bar_is_on_every_page_of_the_process_and_follows_the_menu_switch(): void
    {
        $pages = ['quan-ly-1' => ['appraisal-cycles.index', 'twin.nodes.index', 'gap-summaries.index', 'appraisal-forms.index'], 'P01' => ['evidences.index', 'twin.my'], 'chuyen-gia' => ['evidence-verifications.index']];
        foreach ([true, false] as $shown) {
            config(['navigation.show_phase_two' => $shown]);
            foreach ($pages as $key => $names) {
                foreach ($names as $name) {
                    $page = $this->as($key)->get(route("backend.{$name}"))->assertOk();
                    $shown ? $page->assertSee('Quy trình đánh giá và phát triển')->assertSee('aria-current="step"', false) : $page->assertDontSee('Quy trình đánh giá và phát triển');
                }
            }
        }
    }
}
