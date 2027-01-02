<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Models\Person;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Support\TwinOverview;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Bản sao số nhìn theo người: hiện có, vị trí cần, còn thiếu; cùng kết luận với báo cáo khoảng cách. */
class TwinOverviewTest extends TestCase
{
    use BuildsCoreTwin;

    private function overview(string $key): object
    {
        return TwinOverview::people(TwinStateNode::query()->official()->where('twin_state_nodes.organization_id', $this->unit()->id)->whereIn('twin_state_nodes.person_id', Person::groupOf($this->person($key)->id)))->sole();
    }

    public function test_verdicts_match_the_gap_report_of_everyone(): void
    {
        foreach (['P01', 'P02', 'P03', 'P04', 'P05', 'P06', 'P07', 'P08', 'P11', 'P15', 'P16'] as $key) {
            $codes  = \Modules\CompetencyFramework\Models\Competency::pluck('code', 'id');
            // Chưa có kết quả nào thì báo cáo ghi "chưa đủ dữ liệu"; ở đây để trống kết luận và ghi "Chưa có kết quả".
            $screen = $this->overview($key)->items->whereNotNull('target')->mapWithKeys(fn ($i) => [substr($codes[$i->competencyId], 4) => $i->category?->value ?? 'insufficient_data'])->sortKeys()->all();
            $this->assertSame($this->gaps($key), $screen, $key);
        }
    }

    public function test_list_has_one_row_per_person_and_groups_add_up(): void
    {
        $this->as('quan-ly-1');
        $page   = $this->get(route('backend.twin.nodes.index'))->assertOk()->assertSee('Cách đọc kết quả');
        $people = $page->viewData('people');
        $this->assertSame($people->total(), $people->pluck('id')->unique()->count());
        $this->assertSame($people->total(), $page->viewData('counts')->sum());
        $page->assertDontSee('Người mẫu P14')->assertDontSee('Người mẫu P13'); // rút đồng ý, chưa đồng ý

        foreach (array_keys(TwinOverview::GROUPS) as $group) {
            $shown = $this->get(route('backend.twin.nodes.index', ['group' => $group]))->assertOk()->viewData('people');
            $this->assertSame($page->viewData('counts')->get($group, 0), $shown->total());
        }
        $this->assertSame(['gap', 'unclear', 'unclear', 'met'], array_map(fn ($key) => $this->overview($key)->group, ['P05', 'P16', 'P08', 'P07'])); // P07 chỉ thấp ở năng lực không bắt buộc

        // Tìm không cần gõ dấu.
        $found = $this->get(route('backend.twin.nodes.index', ['q' => 'nguoi mau p02']))->assertOk()->viewData('people');
        $this->assertSame([$this->person('P02')->id], $found->pluck('id')->all());
        $this->get(route('backend.twin.nodes.index', ['q' => 'không có ai']))->assertOk()->assertSee('Không có ai khớp bộ lọc');

        // Bảng Tabulator đọc lại chính trang này: sắp xếp, số dòng và phân trang đều do máy chủ làm.
        $list  = fn (array $query) => $this->get(route('backend.twin.nodes.index', $query))->assertOk()->assertSee('data-list-table', false)->viewData('people');
        $ratio = fn (object $p) => $p->required ? $p->met / $p->required : -1;
        $names = $list(['sort' => 'name', 'dir' => 'desc', 'size' => 50])->pluck('name');
        $this->assertSame($names->sortDesc()->values()->all(), $names->all());
        $met = $list(['sort' => 'met', 'size' => 50])->map($ratio)->values();
        $this->assertSame($met->sort()->values()->all(), $met->all());
        $this->assertSame([10, 1], [$list(['size' => 10])->count(), $list(['size' => 10, 'page' => 2])->count()]);
        $this->assertSame($people->pluck('id')->all(), $list(['sort' => 'la', 'size' => 9999])->pluck('id')->all()); // giá trị lạ thì bỏ qua

        $this->get('/dashboard/twin/nodes?group[]=x&sort[]=z&q[]=y&page=-3')->assertOk();
    }

    public function test_detail_says_what_is_missing_and_what_to_do(): void
    {
        $this->as('quan-ly-1');
        $this->get(route('backend.twin.nodes.show', $this->node('P05', 'LOI-01')))->assertOk()
            ->assertSee('còn thiếu')->assertSee('Vị trí cần')->assertSee('Cần làm được ở cấp')->assertSee('Vì sao có kết quả này')
            ->assertSee(route('backend.twin.nodes.show', $this->node('P05', 'LOI-02')))->assertDontSee('Kiểm tra bản ghi');
        $this->get(route('backend.twin.nodes.show', $this->node('P16', 'LOI-02')))->assertOk()->assertSee('không còn hiệu lực')->assertSee('chấm lại');
        $this->get(route('backend.twin.nodes.show', $this->node('P08', 'LOI-03')))->assertOk()->assertSee('Chưa đủ dữ liệu để xếp cấp');
        $this->get(route('backend.twin.nodes.show', $this->node('P02', 'LOI-01')))->assertOk()->assertSee('Chi tiết kết quả lần 1')->assertSee('Chi tiết kết quả lần 2');
    }

    public function test_next_steps_lead_to_prefilled_forms(): void
    {
        $page = $this->as('P11')->get(route('backend.twin.nodes.show', $this->node('P11', 'LOI-03')))->assertOk()->assertSee('Đang làm được ở cấp Thành thạo (3/5)')
            ->assertSee('Tự đánh giá cao hơn kết quả 2 điểm')->assertDontSee('Tổng hợp để đặt lớp')->assertDontSee('Xem người khác trong đơn vị');
        $url = route('backend.evidences.create', ['criterion_id' => $this->criterion('LOI-03', 4)]);
        $page->assertSee($url);
        $this->get($url)->assertOk()->assertSee($this->criterion('LOI-03', 4));

        // Quản lý: có lối đặt lớp, chuyển người; chỉ được nộp thay khi đơn vị cho phép.
        $show = fn () => $this->as('quan-ly-1')->get(route('backend.twin.nodes.show', $this->node('P11', 'LOI-03')))->assertOk();
        $policy = fn (string $value) => \Modules\Organization\Models\OrganizationSetting::updateOrCreate(['organization_id' => $this->unit()->id, 'key' => 'evidence.submission_policy'], ['value' => $value]);
        $policy('owner');
        $page = $show()->assertSee('Tổng hợp để đặt lớp')->assertSee('Mở đợt đánh giá')->assertDontSee('evidences/create');
        $this->assertNotContains($this->person('P14')->id, $page->viewData('colleagues')->pluck('id')); // đã rút đồng ý
        $this->assertNotContains($this->person('P13')->id, $page->viewData('colleagues')->pluck('id'));
        $policy('staff');
        $show()->assertSee(route('backend.evidences.create', ['person_id' => $this->person('P11')->id, 'criterion_id' => $this->criterion('LOI-03', 4)]));
    }

    public function test_worker_sees_own_results_only(): void
    {
        $page = $this->as('P01')->get(route('backend.twin.my'))->assertOk()->assertSee('Vị trí cần')->assertDontSee('Người mẫu P02');
        $this->assertCount(1, $page->viewData('units'));
        $this->get(route('backend.twin.nodes.show', $this->node('P01', 'LOI-01')))->assertOk()->assertSee('Các năng lực của bạn');
        $this->get(route('backend.twin.nodes.show', $this->node('P02', 'LOI-01')))->assertForbidden();
        $this->get(route('backend.twin.nodes.index'))->assertForbidden();
        $this->as('P13')->get(route('backend.twin.my'))->assertOk()->assertSee('Bạn chưa có kết quả nào');

        // Người ở hai đơn vị thấy hai phần riêng.
        $this->assertCount(2, $this->as('P12')->get(route('backend.twin.my'))->assertOk()->assertSee($this->unit(SeedCoreTwin::AGENCY)->name)->viewData('units'));
        // Đã rút đồng ý vẫn xem được của chính mình.
        $this->as('P14')->get(route('backend.twin.nodes.show', $this->node('P14', 'LOI-01')))->assertOk();
    }
}
