<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\User;
use App\Services\AccountLinker;
use App\Services\PersonMerger;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Gắn tài khoản mới vào người đã được điều tra, qua số định danh cán bộ nhập. */
class AccountLinkTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private const NUMBER = '999922220001';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->demo('admin');
        RateLimiter::clear("identity-lookup:{$this->admin->id}");
        $this->actingAs($this->admin);
    }

    private function create(array $data = [])
    {
        return $this->from(route('backend.users.create'))->post(route('backend.users.store'), [...['name' => 'Người Thử', 'email' => 'gan.' . uniqid() . 'x' . '@gmail.com', 'password' => 'Mat-khau-2027!', 'password_confirmation' => 'Mat-khau-2027!',
            'organization_id' => $this->org()->id, 'system_role' => 'individual', 'org_role' => 'member', 'is_active' => 1, 'national_id' => self::NUMBER], ...$data]);
    }

    public function test_links_to_the_existing_person_without_a_second_row(): void
    {
        $person = $this->worker(self::NUMBER);
        $count  = Person::count();
        $this->create(['email' => 'gan.a@gmail.com'])->assertSessionHasNoErrors();
        $user = User::where('email', 'gan.a@gmail.com')->sole();
        $this->assertSame([$count, $user->id], [Person::count(), $person->fresh()->user_id]);
        $this->assertSame(1, $person->memberships()->activeNow()->count());
        $this->assertDatabaseHas('activity_log', ['action' => 'identity.linked', 'subject_id' => $person->id]);

        $this->create(['email' => 'gan.b@gmail.com'])->assertSessionHasErrors('national_id'); // đã có tài khoản khác
        $this->assertDatabaseMissing('users', ['email' => 'gan.b@gmail.com']);
    }

    public function test_merged_row_resolves_to_the_main_row(): void
    {
        [$child, $main] = [$this->worker(null), $this->worker(self::NUMBER)];
        app(PersonMerger::class)->merge($child, $main, $this->admin, 'Trùng', 'BB');
        // Số nằm ở dòng phụ: trường hợp dữ liệu cũ, tạo thẳng trong CSDL.
        DB::table('person_identifiers')->where('person_id', $main->id)->update(['person_id' => $child->id]);
        $this->create()->assertSessionHasNoErrors();
        $this->assertNotNull($main->fresh()->user_id);
        $this->assertNull($child->fresh()->user_id);
    }

    public function test_unknown_or_out_of_scope_number_gives_nothing_away(): void
    {
        $this->create(['national_id' => '999922229999'])->assertSessionHasNoErrors(); // không có ai: cứ tạo như thường
        $this->assertSame(0, (int) $this->logged('identity.lookup', 'matched')); // không khớp vẫn ghi nhật ký

        $person = $this->worker(self::NUMBER);
        $person->consents()->sole()->withdraw();
        $this->create(['email' => 'gan.c@gmail.com'])->assertSessionHasNoErrors();
        $this->assertNull($person->fresh()->user_id); // hết đồng ý thì coi như không có
    }

    public function test_only_permitted_staff_synthetic_numbers_same_name_and_limited_tries(): void
    {
        $person = $this->worker(self::NUMBER);
        $this->create(['national_id' => '001099000001'])->assertSessionHasErrors('national_id'); // số thật bị chặn
        $this->create(['name' => 'Tên Khác Hẳn'])->assertSessionHasErrors('national_id');
        $this->assertNull($person->fresh()->user_id);

        for ($i = 0; $i < 20; $i++) {
            RateLimiter::hit("identity-lookup:{$this->admin->id}", 3600);
        }
        $this->create()->assertSessionHasErrors('national_id');

        $this->actingAs($this->demo('business_admin'))->get(route('backend.users.create'))->assertDontSee('national_id');
        $this->create()->assertForbidden();
    }

    public function test_number_never_reaches_session_log_or_error_report(): void
    {
        $this->worker(self::NUMBER);
        $lines = [];
        Log::listen(function ($event) use (&$lines) {
            $lines[] = $event->message . json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR) . (($event->context['exception'] ?? null) instanceof \Throwable ? (string) $event->context['exception'] : '');
        });
        $clean = function (string $where) {
            $this->assertStringNotContainsString(self::NUMBER, serialize(session()->all()), "session: {$where}");
            $this->assertStringNotContainsString(self::NUMBER, DB::table('activity_log')->get()->toJson() . DB::table('activity_log_contexts')->get()->toJson() . DB::table('activity_log_http')->get()->toJson(), "nhật ký: {$where}");
        };

        $this->create(['email' => 'khong-hop-le'])->assertSessionHasErrors('email');
        $clean('lỗi ở ô khác');
        $this->assertNull(old('national_id'));
        $this->create(['name' => 'Tên Khác'])->assertSessionHasErrors('national_id');
        $clean('sai họ tên');
        $this->create(['national_id' => self::NUMBER . '9'])->assertSessionHasErrors('national_id');
        $clean('sai định dạng');
        $this->get(route('backend.users.create'))->assertOk()->assertDontSee(self::NUMBER);

        $this->mock(AccountLinker::class)->shouldReceive('find')->andThrow(new RuntimeException('Hỏng giữa chừng'));
        $this->create()->assertStatus(500)->assertDontSee(self::NUMBER);
        $clean('lỗi 500');
        $this->assertNotEmpty($lines);
        $this->assertStringNotContainsString(self::NUMBER, implode("\n", $lines));
        $this->app->forgetInstance(AccountLinker::class);

        $this->create()->assertSessionHasNoErrors();
        $clean('thành công');
    }
}
