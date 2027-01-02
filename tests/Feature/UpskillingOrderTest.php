<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Enums\RoleEnum;
use App\Models\TrainingOfferingCompetency;
use App\Models\TrainingOrder;
use App\Models\TrainingOrderParticipant;
use App\Models\User;
use App\Services\TrainingOrderWriter;
use App\Services\UpskillingOrders;
use App\Services\UpskillingOverview;
use App\Notifications\PeriodNotice;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\OrderApproval;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\BuildsUpskilling;
use Tests\TestCase;

/** Đơn đào tạo nâng cao: hạn mức, khớp khóa học, duyệt nội bộ, cơ sở đào tạo không biết học viên là ai. */
class UpskillingOrderTest extends TestCase
{
    use BuildsUpskilling, DatabaseTransactions;

    public function test_quota_and_quantities(): void
    {
        $this->assertSame(['needs' => 13, 'open' => 7, 'trained' => 0, 'left' => 6], app(UpskillingOrders::class)->quotas($this->summary())[$this->competency('LOI-01')]);
        $this->refuses('chỉ còn đặt được 6', fn () => $this->place('K1', ['LOI-01' => [0, 3, 7]]));
        $this->refuses('chỉ có 4 người đang ở khoảng cấp', fn () => $this->place('K3', ['LOI-01' => [1, 2, 5]]));
        $this->refuses('cấp bắt đầu phải thấp hơn', fn () => $this->place('K1', ['LOI-01' => [2, 2, 1]]));
        $this->refuses('không quá mục tiêu Thành thạo (3/5)', fn () => $this->place('K2', ['LOI-01' => [2, 4, 1]]));
        $this->refuses('Số người của đơn phải từ 3', fn () => $this->place('K1', ['LOI-01' => [0, 3, 3]], 2));
        $this->refuses('Số người của đơn phải từ 3', fn () => $this->place('K1', ['LOI-01' => [0, 3, 3]], 4));

        $order = $this->place('K1', ['LOI-01' => [0, 3, 6]]);
        $this->assertSame(['sent', 0], [$order->status->value, $this->left()]);
        $this->refuses('chỉ còn đặt được 0', fn () => $this->place('K1', ['LOI-01' => [0, 3, 1]]));
        app(TrainingOrderWriter::class)->cancel($order, null, $this->user('quan-ly-1'));
        $this->assertSame(6, $this->left());
    }

    public function test_finished_orders_are_not_subtracted_twice(): void
    {
        $order  = $this->running();
        $writer = app(TrainingOrderWriter::class);
        $this->refuses('từ 0 đến 5', fn () => $writer->complete($order, 6, $this->user('boi-duong-1')));
        $writer->complete($order, 4, $this->user('boi-duong-1'));
        // Khai đã dạy 4 trong 5 người: 1 chỗ được trả lại, 4 chỗ chờ đánh giá lại.
        $this->assertSame(['needs' => 13, 'open' => 2, 'trained' => 4, 'left' => 7], app(UpskillingOrders::class)->quotas($this->summary())[$this->competency('LOI-01')]);

        // Bản tổng hợp mới chốt sau khi đơn xong đã đếm lại những người đó, nên không trừ đơn cũ nữa.
        $this->travel(5)->seconds();
        $new = $this->newSummary();
        $this->assertSame(['needs' => 13, 'open' => 2, 'trained' => 0, 'left' => 11], app(UpskillingOrders::class)->quotas($new)[$this->competency('LOI-01')]);
        $this->refuses('mới nhất', fn () => $this->place('K1', ['LOI-01' => [0, 3, 1]], summary: $order->gapSummary));
    }

    public function test_database_refuses_impossible_rows(): void
    {
        $order  = $this->running();
        $line   = $order->lines()->sole();
        $course = $this->course('K7');
        $checks = [
            'training_orders_trained'              => fn () => DB::table('training_orders')->where('id', $order->id)->update(['trained_quantity' => 6]),
            'So nguoi cua mot nang luc'            => fn () => DB::table('training_order_competencies')->where('id', $line->id)->update(['quantity' => 6]),
            'khong duoc vuot so nguoi'             => fn () => DB::table('training_orders')->where('id', $order->id)->update(['quantity' => 4]),
            'training_order_competencies_levels'   => fn () => DB::table('training_order_competencies')->where('id', $line->id)->update(['from_level' => 3, 'entry_level' => null, 'exit_level' => null]),
            'training_offering_competencies_levels' => fn () => DB::table('training_offering_competencies')->where('training_offering_id', $course->id)->update(['entry_level' => 3]),
            'training_orders_type'                 => fn () => DB::table('training_orders')->where('id', $order->id)->update(['is_synthetic' => false]),
            'training_orders_status'               => fn () => DB::table('training_orders')->where('id', $order->id)->update(['status' => 'cho_duyet']),
            'training_order_participants_synthetic_only' => fn () => DB::table('training_order_participants')->where('training_order_id', $order->id)->update(['is_synthetic' => false]),
        ];
        foreach ($checks as $name => $do) {
            try {
                DB::transaction($do);
                $this->fail("CSDL không chặn {$name}");
            } catch (QueryException $e) {
                $this->assertStringContainsString($name, $e->getMessage());
            }
        }
        $this->refuses('đầu vào phải thấp hơn', fn () => TrainingOfferingCompetency::create(['training_offering_id' => $course->id, 'framework_version_id' => $this->summary()->framework_version_id, 'competency_id' => $this->competency('LOI-01'), 'entry_level' => 2, 'exit_level' => 2]));

        // Kỳ đã chốt thì phần khai năng lực của khóa cũng khóa theo.
        DB::table('reporting_periods')->where('id', $course->period_id)->update(['code' => 'THU-2027', 'status' => 'da_chot', 'approved_by' => $this->user('quan-ly-1')->id, 'locked_at' => now()]);
        $this->expectExceptionMessageMatches('/Ky bao cao da chot/');
        DB::table('training_offering_competencies')->where('training_offering_id', $course->id)->update(['entry_level' => 1]);
    }

    public function test_which_course_fits_whom(): void
    {
        $orders = app(UpskillingOrders::class);
        $fits   = fn (string $position, array $lines) => (function () use ($orders, $position, $lines) {
            $summary = $this->summary($position) ?? $this->newSummary($position);

            return $orders->courses($summary)->filter(fn ($course) => $orders->blockers($course, $this->lines($lines), $summary->framework_version_id) === [])
                ->map(fn ($course) => collect(['K1', 'K2', 'K3', 'K4', 'K5', 'K6', 'K7', 'K8'])->first(fn ($name) => $this->course($name)->id === $course->id))->filter()->sort()->values()->all();
        })();
        $this->newSummary('LOI-VT-02');
        $this->newSummary('LOI-VT-03');

        $this->assertSame(['K1'], $fits('LOI-VT-01', ['LOI-01' => [0, 3, 1]]));
        $this->assertSame(['K1', 'K3'], $fits('LOI-VT-01', ['LOI-01' => [1, 2, 1]]));
        $this->assertSame(['K1', 'K2', 'K4'], $fits('LOI-VT-01', ['LOI-01' => [2, 3, 1]]));
        $this->assertSame(['K1', 'K3', 'K5'], $fits('LOI-VT-01', ['LOI-05' => [2, 3, 1]]));

        // P03 (vị trí Dữ liệu): 01, 06 ở L2 và 02, 03, 04 ở L1. K4 bao trọn cả năm.
        $this->assertSame(['K4'], $fits('LOI-VT-02', ['LOI-01' => [2, 4, 1], 'LOI-06' => [2, 4, 1], 'LOI-02' => [1, 3, 1], 'LOI-03' => [1, 3, 1], 'LOI-04' => [1, 3, 1]]));
        $this->assertSame([], $fits('LOI-VT-02', ['LOI-01' => [1, 4, 1]])); // K4 nhận từ L2
        // Trưởng phòng: K6 chỉ nhận người đã ở L3 và không dạy 01.
        $head = ['LOI-02' => [3, 4, 1], 'LOI-03' => [3, 4, 1], 'LOI-04' => [3, 4, 1], 'LOI-07' => [3, 4, 1], 'LOI-08' => [3, 4, 1]];
        $this->assertSame(['K6'], $fits('LOI-VT-03', $head));
        $this->assertSame([], $fits('LOI-VT-03', $head + ['LOI-01' => [2, 3, 1]]));
        $this->assertSame([], $fits('LOI-VT-03', ['LOI-07' => [2, 4, 1]]));

        $this->refuses('chưa được xác nhận', fn () => $this->place('K7', ['LOI-01' => [0, 3, 1]]));
        $this->refuses('chưa khai năng lực đầu ra', fn () => $this->place('K8', ['LOI-01' => [0, 3, 1]]));
        $this->refuses('Không dạy', fn () => $this->place('K5', ['LOI-01' => [2, 3, 1]]));
        $this->refuses('khóa dạy từ Nhận biết (1/5) tới Thực hành (2/5)', fn () => $this->place('K3', ['LOI-01' => [0, 2, 1]]));

        // Đơn vị mẫu không ghép với cơ sở thật.
        DB::table('organizations')->where('id', $this->course('K1')->organization_id)->update(['is_synthetic' => false]);
        $this->refuses('không dành cho đơn vị', fn () => $this->place('K1', ['LOI-01' => [0, 3, 1]]));
    }

    public function test_direct_send_and_internal_approval(): void
    {
        $this->assertSame(OrderApproval::DIRECT, OrderApproval::of($this->unit()->id));
        config(['training.order_approval_mode' => 'gia-tri-la']);
        $this->assertSame(OrderApproval::REQUIRED, OrderApproval::of($this->unit()->id));
        config(['training.order_approval_mode' => OrderApproval::DIRECT]);

        $this->as('duyet-don')->put(route('backend.training-orders.approval-mode'), ['mode' => 'require_approval'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_log', ['action' => 'training_order.approval_mode_changed']);
        Notification::fake();
        $order = $this->place('K1', ['LOI-01' => [0, 3, 6]]);
        $this->assertSame(['pending_internal_approval', null, 0], [$order->status->value, $order->sent_at, $this->left()]); // đã giữ chỗ
        Notification::assertSentTo($this->user('duyet-don'), PeriodNotice::class);
        Notification::assertNotSentTo([$this->user('quan-ly-1'), $this->user('boi-duong-1')], PeriodNotice::class);

        $this->as('boi-duong-1')->get(route('backend.training-orders.show', $order))->assertNotFound();
        $this->get(route('backend.training-orders.index'))->assertOk()->assertViewHas('upskilling', fn ($rows) => $rows->doesntContain(fn ($row) => $row['order']->is($order)));
        $this->post(route('backend.training-orders.accept', $order))->assertNotFound();
        $this->as('quan-ly-1')->post(route('backend.training-orders.approve', $order))->assertForbidden(); // người lập không tự duyệt
        $this->as('quan-ly-2')->post(route('backend.training-orders.approve', $order))->assertNotFound();

        $this->as('duyet-don')->post(route('backend.training-orders.return', $order), ['note' => 'Giảm bớt'])->assertSessionHasNoErrors();
        $this->assertSame(['draft', 'Giảm bớt', 6], [$order->fresh()->status->value, $order->fresh()->returned_reason, $this->left()]);
        $other = $this->place('K1', ['LOI-01' => [0, 3, 3]]);
        $this->as('quan-ly-1')->post(route('backend.training-orders.submit', $order))->assertSessionHasErrors(); // chỗ đã bị đơn khác lấy
        app(TrainingOrderWriter::class)->cancel($other, null, $this->user('quan-ly-1'));
        $this->post(route('backend.training-orders.submit', $order))->assertSessionHasNoErrors();
        $this->as('duyet-don')->post(route('backend.training-orders.approve', $order))->assertSessionHasNoErrors();
        $this->assertSame(['sent', $this->user('duyet-don')->id], [$order->fresh()->status->value, $order->fresh()->approved_by]);
        $this->as('boi-duong-1')->get(route('backend.training-orders.show', $order))->assertOk();

        $this->expectException(QueryException::class);
        DB::table('training_orders')->where('id', $order->id)->update(['approved_by' => null]); // phải duyệt mà chưa ai duyệt
    }

    public function test_provider_only_learns_the_numbers_in_the_order(): void
    {
        $order = $this->running();
        $names = $order->participants()->with('person')->get()->pluck('person.full_name');
        $this->assertCount(2, $names);
        $this->as('quan-ly-1')->get(route('backend.training-orders.show', $order))->assertOk()->assertSee($names[0])->assertSee('Học viên (2/5)');

        Notification::fake();
        app(TrainingOrderWriter::class)->complete($order, 4, $this->user('boi-duong-1'));
        $sent = Notification::sent($this->user('quan-ly-1'), PeriodNotice::class);
        $this->assertCount(1, $sent);
        $page = $this->as('boi-duong-1')->get(route('backend.training-orders.show', $order))->assertOk();
        $page->assertViewHas('learners', null)->assertDontSee('Học viên (')->assertDontSee('Bản tổng hợp khoảng cách')->assertDontSee('Hãy kiểm tra lại với cơ sở');
        $list = $this->get(route('backend.training-orders.index'))->assertOk();
        foreach ($names as $name) {
            $page->assertDontSee($name);
            $list->assertDontSee($name);
        }
        $this->as('quan-ly-1')->get(route('backend.training-orders.show', $order))->assertSee('Hãy kiểm tra lại với cơ sở'); // khai 4, ghi 0

        // Cơ sở không gọi được các đường dẫn về học viên.
        $row = $order->participants()->first();
        $this->as('boi-duong-1')->post(route('backend.training-orders.participants.store', $order), ['person_id' => $row->person_id, 'lines' => [$order->lines()->first()->id]])->assertForbidden();
        $this->as('quan-ly-2')->put(route('backend.training-orders.participants.update', [$order, $row]), ['status' => 'completed'])->assertNotFound();
        $this->as('boi-duong-2')->get(route('backend.training-orders.show', $order))->assertNotFound();

        // Thông báo và nhật ký của đơn không có tên hay mã người; nhật ký về học viên không gắn với đơn.
        $people = $order->participants()->pluck('person_id');
        $texts  = $sent->map(fn ($notice) => json_encode($notice->toDatabase($this->user('quan-ly-1'))))
            ->merge(DB::table('activity_log')->where('subject_id', $order->id)->get()->map(fn ($log) => json_encode([$log, DB::table('activity_log_contexts')->where('log_id', $log->id)->get()])));
        $this->assertNotEmpty($texts);
        foreach ([...$names, ...$people] as $secret) {
            $this->assertFalse($texts->contains(fn ($text) => str_contains($text, (string) $secret)), "Lộ {$secret}");
        }
        $learnerLog = DB::table('activity_log')->where('action', 'training_participant.added')->orderByDesc('id')->first();
        $this->assertSame((new TrainingOrderParticipant())->getActivityLabel(), $learnerLog->subject_label);
        $this->assertStringNotContainsString($order->id, json_encode(DB::table('activity_log_contexts')->where('log_id', $learnerLog->id)->get()));
    }

    public function test_accepting_copies_the_course_and_hides_the_reason_from_the_provider(): void
    {
        $order = $this->place('K1', ['LOI-01' => [2, 3, 6]]);
        $this->assertNull($order->course_name);
        // Đơn vị lập lại bản tổng hợp và nhu cầu giảm: cơ sở chỉ được báo chung, không thấy số người.
        $twin = TrainingOrder::where('organization_id', $this->unit()->id)->where('status', 'sent')->whereKeyNot($order->id)->sole();
        DB::table('training_order_competencies')->where('training_order_id', $twin->id)->update(['quantity' => 2, 'to_level' => 3, 'from_level' => 1]); // K3 chỉ dạy tới L2
        $this->as('boi-duong-2')->post(route('backend.training-orders.accept', $twin))->assertSessionHasErrors();
        $this->assertStringNotContainsString('Thực hành', session('errors')->first());

        $this->as('boi-duong-1')->post(route('backend.training-orders.accept', $order))->assertSessionHasNoErrors();
        $line = $order->lines()->sole();
        $this->assertSame([$this->course('K1')->academicMajor->name, 0, 3], [$order->fresh()->course_name, $line->entry_level, $line->exit_level]);
    }

    public function test_screens_place_an_order_and_keep_it_out_of_province_numbers(): void
    {
        $summary = $this->summary();
        $id      = $this->competency('LOI-01');
        $query   = ['summary' => $summary->id, 'lines' => [$id => ['on' => 1, 'from_level' => 2, 'to_level' => 3, 'quantity' => 3]]];
        $this->as('quan-ly-1')->get(route('backend.training-orders.upskilling.create', ['summary' => $summary->id]))->assertOk()->assertSee('Tìm khóa học');
        $this->get(route('backend.training-orders.upskilling.create', $query))->assertOk()->assertSee('Khớp mọi năng lực đã chọn')->assertSee('Khóa chưa khai năng lực đầu ra');
        $this->post(route('backend.training-orders.upskilling.store'), $query + ['offering_id' => $this->course('K2')->id, 'quantity' => 3, 'needed_by' => today()->addMonth()->format('Y-m-d')])->assertSessionHasNoErrors();
        $order = TrainingOrder::where('training_offering_id', $this->course('K2')->id)->sole();
        $this->get(route('backend.training-orders.show', $order))->assertOk()->assertSee('Thực hành (2/5) → Thành thạo (3/5)');
        $this->get(route('backend.training-orders.index'))->assertOk()->assertSee('Đơn đào tạo nâng cao');
        $this->assertNull($order->period_id);

        // Người xem số liệu đào tạo toàn tỉnh không thấy đơn nâng cao trong danh sách đơn của mình.
        TenantContext::flush();
        $regulator = User::where('email', 'regulator@demo.test')->firstOrFail();
        setPermissionsTeamId($regulator->organization_id);
        $regulator->syncRoles([RoleEnum::LaborDepartment->value]); // vai trò xem số liệu đào tạo toàn tỉnh
        $regulator->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($regulator->fresh())->get(route('backend.training-orders.index'))->assertOk()->assertViewHas('upskilling', fn ($rows) => $rows->isEmpty());
        TenantContext::flush();
        $admin = User::where('email', 'super-admin@system.local')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin->fresh())->get(route('backend.training-orders.show', $this->running()))->assertNotFound(); // chi tiết đơn có số nhỏ, chỉ hai bên mở được
        $this->actingAs($admin->fresh())->get(route('backend.training-orders.upskilling.create', ['summary' => $summary->id]))->assertForbidden();

        $page = fn () => $this->get(route('backend.training-data.show', ['offerings', $this->course('K7')]))->assertOk();
        $this->as('boi-duong-3');
        $page()->assertSee('Thêm năng lực')->assertSee('Năng lực đầu ra');
        $this->post(route('backend.training-data.competencies.store', $this->course('K7')), ['standard' => "{$summary->framework_version_id}:{$id}", 'entry_level' => 1, 'exit_level' => 3])->assertSessionHasNoErrors();
        $this->post(route('backend.training-data.competencies.store', $this->course('K7')), ['standard' => "{$summary->framework_version_id}:{$id}", 'entry_level' => 1, 'exit_level' => 3])->assertSessionHasErrors();
        $this->post(route('backend.training-data.competencies.store', $this->course('K6')), ['standard' => "{$summary->framework_version_id}:{$id}", 'entry_level' => 1, 'exit_level' => 3])->assertSessionHasErrors(); // đã xác nhận
        $this->delete(route('backend.training-data.competencies.destroy', [$this->course('K7'), $this->course('K7')->competencies()->where('competency_id', $id)->sole()]))->assertSessionHasNoErrors();
        $this->as('boi-duong-1')->delete(route('backend.training-data.destroy', ['offerings', $this->course('K1')]))->assertSessionHasErrors();
    }

    public function test_overseers_see_totals_and_states_but_no_people(): void
    {
        $order = $this->running();
        app(TrainingOrderWriter::class)->placeUpskilling($this->summary(), $this->course('K1')->id, 6, $this->lines(['LOI-01' => [0, 3, 6]]), today()->addMonth()->format('Y-m-d'), 'Ghi chú riêng của đơn vị', $this->user('quan-ly-1'));
        $names = $order->participants()->with('person')->get()->pluck('person.full_name');
        $role  = Role::findOrCreate('cap-tren-thu', 'web');
        $role->givePermissionTo('training_order.oversee');
        $boss  = User::where('email', 'regulator@demo.test')->firstOrFail();
        $boss->forceFill(['two_factor_confirmed_at' => now()])->save();
        $admin = User::where('email', 'super-admin@system.local')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->as('quan-ly-1')->get(route('backend.training-orders.index'))->assertOk()->assertViewHas('overview', null);
        TenantContext::flush();
        $this->actingAs($boss->fresh())->get(route('backend.training-orders.index'))->assertForbidden(); // chưa có quyền
        setPermissionsTeamId($boss->organization_id);
        $boss->syncRoles([$role]);

        foreach ([$boss, $admin] as $user) {
            TenantContext::flush();
            $page     = $this->actingAs($user->fresh())->get(route('backend.training-orders.index'))->assertOk()->assertSee('Đơn đào tạo nâng cao của các đơn vị')->assertDontSee('Ghi chú riêng')->assertDontSee('Học viên');
            $overview = $page->viewData('overview');
            // Đơn đã gửi: 2 + 6 = 8 người, đang học 5.
            $this->assertSame([13, 8, 5], [$overview['people'], $overview['statuses']['sent']['people'], $overview['statuses']['in_progress']['people']]);
            $this->assertCount(3, $overview['orders']);
            $this->assertArrayNotHasKey('quantity', $overview['orders']->first()->getAttributes()); // số của từng đơn không ra tới trang
            foreach ($names as $name) {
                $page->assertDontSee($name);
            }
            $this->get(route('backend.training-orders.show', $order))->assertStatus($user->is($boss) ? 403 : 404);
        }

        // Dạy 3 trong 5 người: hai phần đều dưới ngưỡng nên ẩn cả hai.
        app(TrainingOrderWriter::class)->complete($order, 3, $this->user('boi-duong-1'));
        $overview = app(UpskillingOverview::class)->build();
        $this->assertSame([13, 5, null, null, true], [$overview['people'], $overview['statuses']['completed']['people'], $overview['trained'], $overview['untrained'], $overview['hidden']]);
        $this->assertCount(1, app(UpskillingOverview::class)->build('completed')['orders']);
        // Một nhóm dưới ngưỡng thì phải ẩn thêm nhóm nữa, nếu không lấy tổng trừ ra được.
        DB::table('training_orders')->where('order_type', 'upskilling')->where('status', 'sent')->where('quantity', 6)->update(['status' => 'cancelled']);
        $overview = app(UpskillingOverview::class)->build();
        $this->assertSame([7, null, null, null], [$overview['people'], $overview['statuses']['sent']['people'], $overview['statuses']['completed']['people'], $overview['trained']]);
    }

    public function test_a_newer_role_profile_blocks_new_orders(): void
    {
        $summary = $this->summary();
        $this->assertNull(app(UpskillingOrders::class)->staleReason($summary));
        DB::table('role_profiles')->where('id', $summary->role_profile_id)->update(['status' => 'archived']);
        $this->refuses('Hồ sơ vị trí đã đổi phiên bản', fn () => $this->place('K1', ['LOI-01' => [0, 3, 1]]));
        $this->as('quan-ly-1')->post(route('backend.training-orders.upskilling.store'), ['summary' => $summary->id, 'lines' => [$this->competency('LOI-01') => ['on' => 1, 'from_level' => 0, 'to_level' => 3, 'quantity' => 1]],
            'offering_id' => $this->course('K1')->id, 'quantity' => 1, 'needed_by' => today()->addMonth()->format('Y-m-d')])->assertSessionHasErrors();
    }

    public function test_sample_command_is_reversible_and_never_runs_in_production(): void
    {
        $order = $this->running();
        $this->artisan('sample:core-twin --remove')->assertFailed(); // phải gỡ phần nâng cao trước
        $this->app['env'] = 'production';
        $this->artisan('sample:upskilling')->assertFailed();
        $this->artisan('sample:upskilling --remove')->assertFailed();
        $this->app['env'] = 'testing';

        // Mười bảy người của khung lõi phải trở lại đúng phân tích khoảng cách như trước khi nạp.
        $since = DB::table('gap_summaries')->where('organization_id', $this->unit()->id)->min('created_at');
        $core  = fn () => DB::table('gap_analyses as g')->join('role_profiles as r', 'r.id', '=', 'g.role_profile_id')->where('r.organization_id', $this->unit()->id);
        $first = $core()->where('g.created_at', '<', $since)->pluck('g.id');
        $this->assertGreaterThan($first->count(), $core()->count());
        $this->artisan('sample:upskilling --remove')->assertSuccessful();
        $this->assertEqualsCanonicalizing($first->all(), $core()->pluck('g.id')->all());
        $this->assertSame($first->count(), $core()->where('g.status', 'draft')->count());
        $this->assertSame(0, DB::table('jobs')->where('payload', 'like', "%{$order->id}%")->count());
        $this->assertNull($order->fresh());
        $this->assertSame(0, Organization::where('slug', 'like', 'mau-boi-duong-%')->count());
        $this->assertSame(0, DB::table('gap_summaries')->where('organization_id', $this->unit()->id)->count());
        $this->artisan('sample:core-twin --remove')->assertSuccessful();
        $this->assertSame(0, Organization::where('slug', SeedCoreTwin::ENTERPRISE)->count());
    }
}
