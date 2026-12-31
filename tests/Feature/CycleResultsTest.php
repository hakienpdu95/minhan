<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Support\Navigation;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\Twin\Models\TwinStateNode;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Từ đợt đánh giá đi tiếp được sang Bản sao số và khoảng cách của đúng những người trong đợt. */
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
        $wanted = ['Minh chứng', 'Hàng chờ xác minh', 'Đợt đánh giá', 'Bản sao số trong đơn vị', 'Phân tích khoảng cách', 'Tổng hợp khoảng cách'];
        $this->assertSame($items->pluck('label')->all(), array_values(array_intersect($wanted, $items->pluck('label')->all())));
        $this->assertSame([], $items->firstWhere('label', 'Đợt đánh giá')['children']);
    }

    public function test_lists_only_show_people_of_the_cycle(): void
    {
        $cycle = $this->cycle('T1');
        $ids   = $cycle->personIds();
        $this->as('quan-ly-1');

        $all  = $this->getJson(route('backend.api.twin.nodes', ['size' => 100]))->assertOk()->json('total');
        $rows = $this->getJson(route('backend.api.twin.nodes', ['size' => 100, 'cycle' => $cycle->id]))->assertOk();
        $this->assertGreaterThan(0, $rows->json('total'));
        $this->assertLessThan($all, $rows->json('total'));
        $this->assertSame([], TwinStateNode::whereIn('id', array_column($rows->json('data'), 'id'))->whereNotIn('person_id', $ids)->pluck('id')->all());

        $analyses = $this->get(route('backend.gap-analyses.index', ['cycle' => $cycle->id]))->assertOk()->assertSee('Bỏ lọc')->viewData('analyses');
        $this->assertNotEmpty($analyses);
        $this->assertSame([], $analyses->pluck('person_id')->diff($ids)->all());
        $this->get(route('backend.twin.nodes.index', ['cycle' => $cycle->id]))->assertOk()->assertSee($cycle->name);
    }

    public function test_monitoring_leads_to_each_report(): void
    {
        $cycle = $this->cycle('T0');
        $page  = $this->as('quan-ly-1')->get(route('backend.appraisal-cycles.dashboard', $cycle))->assertOk()->assertSee('Bản sao số của đợt')->assertSee('Khoảng cách của đợt');
        $p01   = $page->viewData('results')[$this->person('P01')->id];
        $this->assertGreaterThan(0, $p01['competencies']);
        $page->assertSee(route('backend.gap-analyses.show', $p01['analysis']));
        $this->assertArrayNotHasKey($this->person('P14')->id, $page->viewData('results')); // đã rút đồng ý

        // Báo cáo cũ hơn kết quả mới nhất thì mời phân tích lại.
        GapAnalysis::whereKey($p01['analysis']->id)->update(['analyzed_at' => now()->subYear()]);
        $page = $this->get(route('backend.appraisal-cycles.dashboard', $cycle))->assertSee('phân tích lại');
        $this->assertTrue($page->viewData('results')[$this->person('P01')->id]['outdated']);

        $row = collect($this->getJson(route('backend.api.appraisal-cycles', ['size' => 100]))->json('data'))->firstWhere('id', $cycle->id);
        $this->assertSame(route('backend.twin.nodes.index', ['cycle' => $cycle->id]), $row['result_links']['twin']);
    }

    public function test_other_units_and_workers_are_refused(): void
    {
        $foreign = ['cycle' => $this->cycle('T0', SeedCoreTwin::AGENCY)->id];
        $this->as('quan-ly-1');
        foreach (['backend.twin.nodes.index', 'backend.api.twin.nodes', 'backend.gap-analyses.index'] as $route) {
            $this->get(route($route, $foreign))->assertForbidden();
        }
        $this->as('P01')->get(route('backend.gap-analyses.index', ['cycle' => $this->cycle()->id]))->assertForbidden();
    }
}
