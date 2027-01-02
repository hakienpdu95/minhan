<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus as MappingStatus;
use Modules\Evidence\Models\Evidence;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Trang chi tiết minh chứng nói rõ: dùng để chấm được không, việc tiếp theo của người đang xem, đang ảnh hưởng tới kết quả nào. */
class EvidenceDetailTest extends TestCase
{
    use BuildsCoreTwin;

    private function sample(string $key): Evidence
    {
        return Evidence::where('person_id', $this->person($key)->id)->whereHas('criterionMappings.citations')->firstOrFail();
    }

    private function page(Evidence $evidence)
    {
        return $this->get(route('backend.evidences.show', $evidence))->assertOk();
    }

    public function test_expired_evidence_says_why_and_what_it_affects(): void
    {
        $evidence = $this->sample('P06');
        $node     = $this->node('P06', 'LOI-05');
        $page     = $this->as('quan-ly-1')->page($evidence)->assertSee('đã hết hiệu lực từ ngày ' . today()->subDay()->format('d/m/Y'))
            ->assertSee('1 kết quả Bản sao số dựa vào minh chứng này cần chấm lại')->assertSee(route('backend.twin.nodes.show', $node))
            ->assertSee('Chờ người xác minh gia hạn')->assertDontSee('Đổi quyết định')->assertDontSee('format_checked'); // người nộp thay không tự xác minh
        $page->assertSee('Ghi 12 nguy cơ thấy được')->assertSee('Dữ liệu giả lập');
        $this->assertSame(['done', 'done', 'fail', 'done', 'done'], array_column($page->viewData('steps'), 1));
        $this->assertSame([true, true], [$page->viewData('usage')->sole()->stale, $page->viewData('usage')->sole()->node->is($node)]);

        // Người xác minh gia hạn ngay tại trang; kết quả cũ vẫn phải chấm lại.
        $this->as('chuyen-gia')->page($evidence)->assertSee('Đổi quyết định')->assertSee('xác minh lại với hạn mới')->assertDontSee(route('backend.twin.nodes.show', $node));
        $url = route('backend.evidences.verification.store', $evidence);
        $this->post($url, ['verification_status' => 'verified', 'expiry_date' => today()->subDay()->toDateString()])->assertSessionHasErrors('expiry_date');
        $this->post($url, ['verification_status' => 'rejected'])->assertSessionHasErrors('transition_reason');
        $this->post($url, ['verification_status' => 'verified', 'expiry_date' => today()->addYear()->toDateString()])->assertSessionHasNoErrors()->assertRedirect(route('backend.evidence-verifications.index'));
        $this->assertSame('manual_review', $evidence->verification()->value('verification_method')->value);
        $this->page($evidence)->assertSee('Dùng để chấm được, đến hết ngày ' . today()->addYear()->format('d/m/Y'));
        $this->assertTrue($node->fresh()->currentSnapshot->has_invalidated_inputs);
    }

    public function test_owner_can_replace_expired_evidence(): void
    {
        $evidence = $this->sample('P01');
        $this->as('P01')->page($evidence)->assertSee('Dùng để chấm được')->assertSee('Là căn cứ của kết quả')->assertDontSee('Nộp bản thay thế')->assertDontSee('Ra quyết định');
        $this->get(route('backend.evidences.create', ['resubmit_of' => $evidence->id]))->assertForbidden();

        $evidence->verification()->update(['verification_status' => 'expired', 'expiry_date' => today()->subDay()]);
        $this->page($evidence)->assertSee('Nộp bản thay thế');
        $this->get(route('backend.evidences.create', ['resubmit_of' => $evidence->id]))->assertOk();
    }

    public function test_queue_searches_sorts_and_pages_on_the_server(): void
    {
        foreach (['P01' => 'Bản A', 'P03' => 'Bản C', 'P04' => 'Bản B'] as $key => $title) {
            $evidence = $this->upload($this->person($key), $this->user($key), $this->unit());
            $evidence->update(['title' => $title]);
            $evidence->verification()->updateOrCreate([], ['verification_status' => 'pending', 'verification_method' => 'manual_review']);
        }
        $this->as('chuyen-gia');
        $titles = fn (array $query) => $this->get(route('backend.evidence-verifications.index', $query))->assertOk()->assertSee('data-list-table', false)->viewData('evidences')->pluck('title')->all();
        $this->assertSame(['Bản C', 'Bản B', 'Bản A'], $titles(['q' => 'Bản ', 'sort' => 'title', 'dir' => 'desc']));
        $this->assertSame(['Bản A', 'Bản C', 'Bản B'], $titles(['q' => 'Bản ', 'sort' => 'person'])); // P01, P03, P04
        $this->assertSame(['Bản C'], $titles(['q' => $this->person('P03')->full_name]));
        $this->assertSame([], $titles(['q' => '%']));
        $this->assertCount(3, $titles(['q' => 'Bản ', 'sort' => ['x'], 'size' => 7]));
    }

    public function test_queue_leads_to_the_page_where_the_decision_is_made(): void
    {
        $evidence = $this->upload($this->person('P01'), $this->user('P01'), $this->unit());
        $mapping  = $evidence->criterionMappings()->create(['criterion_id' => $this->criterion('LOI-01', 3), 'mapping_source' => 'manual', 'status' => 'draft']);
        $evidence->verification()->updateOrCreate([], ['verification_status' => 'pending', 'verification_method' => 'manual_review']);
        $evidence->update(['intake_status' => 'format_checked']);

        $this->as('chuyen-gia')->get(route('backend.evidence-verifications.index'))->assertOk()->assertSee(route('backend.evidences.show', $evidence))->assertSee('Xem và duyệt');
        $this->page($evidence)->assertSee('đang chờ xác minh')->assertSee('Ra quyết định');

        // Duyệt mà chưa đồng ý tiêu chí nào thì chưa chấm được: ở lại trang và nói rõ.
        $this->post(route('backend.evidences.verification.store', $evidence), ['verification_status' => 'verified'])->assertRedirect(route('backend.evidences.show', $evidence));
        $this->page($evidence)->assertSee('chưa dùng để chấm được');
        $this->post(route('backend.criterion-mappings.confirm', $mapping))->assertSessionHasNoErrors();
        $this->page($evidence)->assertSee('Dùng để chấm được.');
        $this->post(route('backend.criterion-mappings.reject', $mapping))->assertSessionHasNoErrors();
        $this->assertSame(MappingStatus::Rejected, $mapping->fresh()->status);

        $this->post(route('backend.evidences.clarification-requests.store', $evidence), ['request_type' => 'missing_file', 'title' => 'Bổ sung sổ kho'])->assertRedirect(route('backend.evidences.show', $evidence));
        $evidence->verification()->update(['verification_status' => 'pending']);
        $this->as('P01')->page($evidence)->assertSee('đang chờ bổ sung thông tin')->assertSee('Bổ sung sổ kho')->assertSee('Trả lời');
    }

    public function test_criterion_text_is_split_into_signs(): void
    {
        $html = Blade::render('<x-criterion-text :text="$t" />', ['t' => 'Làm đúng việc. Chỉ báo: (1) Có sổ; (2) Có <b>ký</b>.']);
        $this->assertStringContainsString('<p>Làm đúng việc.</p>', $html);
        $this->assertStringContainsString('<li>Có sổ</li><li>Có &lt;b&gt;ký&lt;/b&gt;</li>', $html);
        $this->assertStringNotContainsString('<li>', Blade::render('<x-criterion-text :text="$t" />', ['t' => 'Ghi chép theo mẫu.']));
    }
}
