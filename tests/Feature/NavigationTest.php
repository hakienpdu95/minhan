<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role): User
    {
        $user = User::where('email', "{$role}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_config_is_complete_and_cacheable(): void
    {
        $routes = [];
        foreach (config('navigation.groups') as $key => $group) {
            foreach ($group['items'] as $item) {
                $routes[] = $item['route'];
                $this->assertNotEmpty($item['icon']);
                $this->assertSame($key === 'data' && ! in_array($item['route'], ['backend.data-imports.index', 'backend.collection-progress.index', 'backend.period-submissions.index', 'backend.period-corrections.index'], true), isset($item['step']), $item['label']);
                foreach ([$item, ...$item['children'] ?? []] as $link) {
                    $this->assertTrue(Route::has($link['route']), $link['route']);
                }
            }
        }
        $this->assertSame($routes, array_unique($routes));
        $this->assertEquals(config('navigation'), eval('return ' . var_export(config('navigation'), true) . ';'));
    }

    public function test_steps_and_groups_follow_permissions(): void
    {
        $page = $this->actingAs($this->user('training_center'))->get(route('backend.training-data.index'))->assertOk();
        $page->assertSee('5. Đào tạo')->assertSee('7. Duyệt, chốt kỳ')->assertSee('Thu thập số liệu theo kỳ')->assertDontSee('Quản trị hệ thống');

        $id   = '0198c0de-0000-7000-8000-000000000000';
        $urls = array_column(Navigation::steps(auth()->user(), $id), 'url');
        $this->assertSame([4 => route('backend.training-data.index', ['period' => $id])], array_filter($urls));

        foreach (['reporting-periods', 'paper-consents', 'labor-profiles', 'recruitment-demands', 'supply-demand'] as $name) {
            $this->actingAs($this->user('business_admin'))->get(route("backend.{$name}.index"))->assertOk()->assertSee('Quy trình thu thập số liệu');
        }
    }
}
