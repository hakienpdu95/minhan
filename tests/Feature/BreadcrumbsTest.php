<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BreadcrumbsTest extends TestCase
{
    use DatabaseTransactions;

    /** @return list<array{0: string, 1: ?string}> chữ và liên kết của từng mục */
    private function trail(string $url): array
    {
        $html = $this->get($url)->assertOk()->content();
        preg_match('#<nav aria-label="Đường dẫn trang".*?</nav>#s', $html, $nav);
        preg_match_all('#<li[^>]*>(.*?)</li>#s', $nav[0], $items);

        return array_map(fn ($item) => [html_entity_decode(trim(strip_tags($item))), preg_match('#href="([^"]+)"#', $item, $m) ? html_entity_decode($m[1]) : null], $items[1]);
    }

    public function test_trail_leads_from_menu_group_to_the_record_and_back(): void
    {
        $user = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($user->organization_id);
        $this->actingAs($user);
        $period = ReportingPeriod::create(['code' => 'TEST-BC', 'name' => 'T', 'starts_on' => '2020-01-01', 'ends_on' => '2020-12-31']);
        $person = Person::create(['full_name' => 'Lê <b>Thử</b> & Con']);
        Consent::grant($person, Organization::findOrFail($user->organization_id), ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P-BC');
        PersonIdentifier::register($person, '999966667001');
        $profile = LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id, 'birth_year' => 1990]);

        $start = [['Trang chủ', route('backend.dashboard')], ['Thu thập số liệu theo kỳ', null]];
        $list  = ['Hồ sơ lao động', route('backend.labor-profiles.index')];
        $show  = route('backend.labor-profiles.show', $profile);
        $this->assertSame([...$start, ['Hồ sơ lao động', null]], $this->trail(route('backend.labor-profiles.index')));
        $this->assertSame([...$start, $list, ['Lê <b>Thử</b> & Con', null]], $this->trail($show));
        $this->assertSame([...$start, $list, ['Lê <b>Thử</b> & Con', $show], ['Chỉnh sửa', null]], $this->trail(route('backend.labor-profiles.edit', $profile)));
        $this->assertSame([...$start, $list, ['Nhập hồ sơ', null]], $this->trail(route('backend.labor-profiles.create')));
        $this->get($show)->assertDontSee('<b>Thử</b>', false);
    }

    public function test_every_page_has_a_vietnamese_name(): void
    {
        $segments = config('breadcrumbs.segments');
        foreach (array_keys(Route::getRoutes()->getRoutesByName()) as $name) {
            if (! preg_match('/^backend\.(?!api\.)(.+)\.index$/', $name, $m) || str_contains($name, '.api.')) {
                continue;
            }
            $last = last(explode('.', $m[1]));
            $this->assertTrue(Navigation::place($name, null) !== null || array_key_exists($last, $segments), "Trang {$name} chưa có tên trong menu hoặc config/breadcrumbs.php");
        }
    }
}
