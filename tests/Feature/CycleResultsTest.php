<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Support\Navigation;
use Modules\Appraisal\Models\AppraisalCycle;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Từ đợt đánh giá đi tiếp được sang Bản sao số của đúng những người trong đợt. */
class CycleResultsTest extends TestCase
{
    use BuildsCoreTwin;

    private function cycle(string $name = 'T0', string $slug = SeedCoreTwin::ENTERPRISE): AppraisalCycle
    {
        return AppraisalCycle::where('organization_id', $this->unit($slug)->id)->where('name', "Đợt mẫu {$name}")->sole();
    }

    public function test_menu_follows_the_process(): void
    {
        $this->as('quan-ly-1')->get(route('backend.dashboard'));
        config(['navigation.show_phase_two' => true]);
        $items  = collect(Navigation::groups(auth()->user())['assess']['items']);
        $wanted = ['Minh chứng', 'Hàng chờ xác minh', 'Đợt đánh giá', 'Bản sao số trong đơn vị', 'Tổng hợp khoảng cách'];
        $this->assertSame($items->pluck('label')->all(), array_values(array_intersect($wanted, $items->pluck('label')->all())));
        $this->assertSame([], $items->firstWhere('label', 'Đợt đánh giá')['children']);
        $this->get('/dashboard/gap-analyses')->assertNotFound();
    }

    public function test_lists_only_show_people_of_the_cycle(): void
    {
        $cycle = $this->cycle('T1');
        $ids   = $cycle->personIds();
        $this->as('quan-ly-1');

        $people = fn (array $query = []) => $this->get(route('backend.twin.nodes.index', $query))->assertOk()->viewData('people');
        $shown  = $people(['cycle' => $cycle->id]);
        $this->assertGreaterThan(0, $shown->total());
        $this->assertLessThan($people()->total(), $shown->total());
        $this->assertSame([], $shown->pluck('id')->diff($ids)->all());

        $this->get(route('backend.twin.nodes.index', ['cycle' => $cycle->id]))->assertOk()->assertSee($cycle->name);
    }

    public function test_monitoring_leads_to_each_twin(): void
    {
        $cycle = $this->cycle('T0');
        $page  = $this->as('quan-ly-1')->get(route('backend.appraisal-cycles.dashboard', $cycle))->assertOk()->assertSee('Bản sao số của đợt')->assertSee('Đạt 4/4 năng lực vị trí cần');
        $p01   = $page->viewData('results')[$this->person('P01')->id];
        $page->assertSee(route('backend.twin.nodes.show', $p01->firstNodeId));
        $this->assertArrayNotHasKey($this->person('P14')->id, $page->viewData('results')); // đã rút đồng ý
        $this->assertArrayHasKey($this->person('P15')->id, $page->viewData('results')); // hồ sơ đã gộp

        $row = collect($this->getJson(route('backend.api.appraisal-cycles', ['size' => 100]))->json('data'))->firstWhere('id', $cycle->id);
        $this->assertSame(route('backend.twin.nodes.index', ['cycle' => $cycle->id]), $row['results_url']);
    }

    public function test_other_units_and_workers_are_refused(): void
    {
        $foreign = ['cycle' => $this->cycle('T0', SeedCoreTwin::AGENCY)->id];
        $this->as('quan-ly-1');
        $this->get(route('backend.twin.nodes.index', $foreign))->assertForbidden();
        $this->as('P01')->get(route('backend.twin.nodes.index', ['cycle' => $this->cycle()->id]))->assertForbidden();
    }
}
