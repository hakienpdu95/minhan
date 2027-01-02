<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Models\Consent;
use App\Models\Person;
use App\Models\User;
use App\Models\Ward;
use App\Services\AssessmentFlow;
use App\Services\CollectionProgress;
use App\Services\Dashboard\DashboardService;
use App\Shared\Tenancy\TenantContext;
use App\Support\TwinConsent;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\Evidence\Actions\VerifyEvidenceAction;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\User\Support\SystemRoles;
use Tests\BuildsCoreTwin;
use Tests\TestCase;
use ZipArchive;

/** Cổng kiểm tra trước khi chạy thử: đồng ý, việc cần làm, nộp thay, nhật ký, tệp, ngôn ngữ, cấu hình tỉnh. */
class PilotReadinessTest extends TestCase
{
    use BuildsCoreTwin;
    use DatabaseTransactions;

    private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n";

    private function paper(Person $person, array $data = [])
    {
        return $this->post(route('backend.paper-consents.store-twin'), ['person_id' => $person->id, 'proof_reference' => 'PDY-THU-01', 'signed_on' => today()->toDateString(), ...$data]);
    }

    /** Người đang giữ vị trí ở một đơn vị mà chưa đồng ý. */
    private function missing(string $slug = \App\Console\Commands\SeedCoreTwin::ENTERPRISE): Person
    {
        return TwinConsent::missingHolders($this->unit($slug)->id)->firstOrFail();
    }

    // ── P0-1 ──────────────────────────────────────────────────────────

    public function test_manager_records_paper_consent_only_in_their_own_unit(): void
    {
        $unit   = $this->unit();
        $person = $this->missing();
        $this->as('quan-ly-1')->get(route('backend.twin-consents.index', ['state' => 'missing']))->assertOk()->assertSee($person->full_name);
        $this->get(route('backend.paper-consents.create-twin'))->assertOk()->assertDontSee('href="' . route('backend.paper-consents.index') . '"', false); // không dẫn tới trang họ không vào được
        $this->paper($person)->assertSessionHasNoErrors();
        $this->assertTrue(TwinConsent::allows($person->id, $unit->id));
        $consent = Consent::where('person_id', $person->id)->where('organization_id', $unit->id)->where('purpose', ConsentPurpose::CompetencyTwin)->active()->sole();
        $this->assertSame($this->user('quan-ly-1')->id, $consent->recorded_by);

        // Người của đơn vị khác, kể cả khi tự gửi mã đơn vị đó lên.
        $other   = $this->unit(\App\Console\Commands\SeedCoreTwin::AGENCY);
        $foreign = Person::activeIn($other->id)->whereNotIn('persons.id', Person::activeIn($unit->id)->select('persons.id'))->firstOrFail();
        $before  = Consent::where('organization_id', $other->id)->count();
        $this->paper($foreign, ['organization_id' => $other->id])->assertSessionHasErrors();
        $this->assertSame($before, Consent::where('organization_id', $other->id)->count());
        $theirs = Consent::where('organization_id', $other->id)->where('purpose', ConsentPurpose::CompetencyTwin)->whereNotIn('person_id', Person::activeIn($unit->id)->select('persons.id'))->firstOrFail();
        $this->get(route('backend.paper-consents.show', $theirs))->assertNotFound();

        // Phiếu thống kê lao động vẫn không thuộc việc của quản lý đơn vị.
        $this->get(route('backend.paper-consents.index'))->assertForbidden();
        $this->as('P01')->get(route('backend.twin-consents.index'))->assertForbidden();
        $this->paper($person)->assertForbidden();
    }

    public function test_account_holder_agrees_and_withdraws_alone(): void
    {
        config(['navigation.show_phase_two' => true]);
        $unit = $this->unit();
        $this->as('P13')->get(route('backend.my-consents.index'))->assertOk()->assertSee(route('backend.my-consents.grant-twin'), false);
        $this->post(route('backend.my-consents.grant-twin'), ['organization_id' => $unit->id])->assertSessionHasErrors('agree');
        $this->assertFalse(TwinConsent::allows($this->person('P13')->id, $unit->id));

        $this->post(route('backend.my-consents.grant-twin'), ['organization_id' => $unit->id, 'agree' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(TwinConsent::allows($this->person('P13')->id, $unit->id));
        $consent = Consent::where('person_id', $this->person('P13')->id)->where('purpose', ConsentPurpose::CompetencyTwin)->active()->sole();
        $this->assertStringStartsWith('Tự đồng ý trên hệ thống', $consent->proof_reference);

        $outside = $this->unit(\App\Console\Commands\SeedCoreTwin::AGENCY);
        $this->post(route('backend.my-consents.grant-twin'), ['organization_id' => $outside->id, 'agree' => 1])->assertSessionHasErrors();
        $this->assertFalse(TwinConsent::allows($this->person('P13')->id, $outside->id));
    }

    // ── P0-2 ──────────────────────────────────────────────────────────

    public function test_dashboard_lists_waiting_work_for_each_role(): void
    {
        config(['navigation.show_phase_two' => true]);
        $feed = function (string $key) {
            $user = $this->user($key);
            $this->as($key);
            setPermissionsTeamId($user->organization_id);

            return collect(app(DashboardService::class)->getData($user)['action_feed'])->pluck('link', 'title');
        };
        $link = fn ($items, string $part) => $items->first(fn ($url, $title) => str_contains($title, $part));

        $mine = Evidence::where('person_id', $this->person('P01')->id)->where('organization_id', $this->unit()->id)->firstOrFail();
        DB::table('evidence_verifications')->where('evidence_id', $mine->id)->update(['verification_status' => 'pending']);
        $this->assertSame(route('backend.evidences.show', $mine), $link($feed('chuyen-gia'), 'chờ bạn xác minh')); // chỉ một việc thì mở thẳng

        $manager = $feed('quan-ly-1');
        $this->assertSame(route('backend.twin-consents.index', ['state' => 'missing']), $link($manager, 'chưa đồng ý'));
        $this->assertSame(route('backend.twin.nodes.index', ['recheck' => 1]), $link($manager, 'cần chấm lại'));
        $this->get(route('backend.twin.nodes.index', ['recheck' => 1]))->assertOk()->assertSee('cần chấm lại');
        $form = $this->assign('P05', 'T1', 'expert')->form;
        $this->assertSame(route('backend.appraisal-forms.show', $form), $link($feed('quan-ly-1'), 'chờ bạn chấm') ?? $link($feed('quan-ly-1'), 'quá hạn'));

        $this->assertSame(route('backend.my-consents.index'), $link($feed('P13'), 'chưa đồng ý'));
        $this->as('P13')->get(route('backend.dashboard'))->assertOk()->assertDontSee('Mọi thứ đang ổn')->assertSee('Bạn chưa đồng ý');

        DB::table('evidence_verifications')->where('evidence_id', $mine->id)->update(['verification_status' => 'rejected']);
        $this->assertNotNull($link($feed('P01'), 'cần nộp lại'));
        $this->assertSame([], app(AssessmentFlow::class)->todos(User::where('email', 'super-admin@system.local')->firstOrFail()));
    }

    // ── P0-3 ──────────────────────────────────────────────────────────

    public function test_unit_opens_submitting_for_others_but_never_self_verification(): void
    {
        Storage::fake('local');
        $unit    = $this->unit();
        $manager = $this->user('quan-ly-1');
        $owner   = $this->person('P06'); // không có tài khoản
        $save    = fn (string $policy, array $more = []) => $this->put(route('backend.unit-settings.update'), ['submission_policy' => $policy, ...$more]);

        $this->as('quan-ly-1')->get(route('backend.unit-settings.index'))->assertOk()->assertSee('Ai được nộp minh chứng');
        $save('owner')->assertSessionHasNoErrors();
        $this->assertSame('owner', EvidenceSubmissionPolicy::of($unit->id));
        $send = fn () => $this->post(route('backend.evidences.store'), ['person_id' => $owner->id, 'organization_id' => $unit->id, 'title' => 'Nộp thay', 'description' => 'Cho thấy việc đã làm', 'evidence_category' => 'log',
            'source_category' => 'self_declared', 'files' => [UploadedFile::fake()->createWithContent('a.pdf', self::PDF)]]);
        $send();
        $this->assertSame(0, Evidence::where('title', 'Nộp thay')->count());

        $save('staff')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_log', ['action' => 'submission_policy.changed', 'organization_id' => $unit->id]);
        $send()->assertSessionHasNoErrors();
        $evidence = Evidence::where('title', 'Nộp thay')->sole();
        $this->assertSame([$owner->id, $manager->id], [$evidence->person_id, $evidence->submitted_by]);
        $this->get(route('backend.evidences.show', $evidence))->assertOk();
        $this->getJson(route('backend.api.evidences'))->assertOk()->assertJsonFragment(['title' => 'Nộp thay']);

        // Người nộp thay này kiêm chuyên gia, vẫn không tự xác minh được.
        setPermissionsTeamId($unit->id);
        $this->assertFalse($manager->fresh()->can('verify', $evidence));
        try {
            TenantContext::runForOrganization($unit, fn () => app(VerifyEvidenceAction::class)->handle($evidence, $manager->person, $manager, new VerifyEvidenceData('verified')));
            $this->fail('Người nộp tự xác minh được.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('không được tự xác minh', $e->getMessage());
        }
        setPermissionsTeamId($unit->id);
        $this->assertTrue($this->user('chuyen-gia')->can('verify', $evidence));

        // Đơn vị khác không đổi được, người lao động không vào được.
        $other = $this->unit(\App\Console\Commands\SeedCoreTwin::AGENCY);
        $was   = EvidenceSubmissionPolicy::of($other->id);
        $save($was === 'staff' ? 'owner' : 'staff', ['organization_id' => $other->id]);
        $this->assertSame($was, EvidenceSubmissionPolicy::of($other->id));
        $this->as('P01')->get(route('backend.unit-settings.index'))->assertForbidden();
    }

    public function test_one_account_holds_several_roles_without_escalation(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $unit = $this->unit();
        $form = fn (array $data) => ['name' => 'Người kiêm vai', 'email' => 'kiem.vai.thu@gmail.com', 'password' => 'Matkhau123', 'password_confirmation' => 'Matkhau123', 'organization_id' => $unit->id,
            'org_role' => 'member', 'is_active' => 1, ...$data];
        $this->as('quan-ly-1')->get(route('backend.users.create'))->assertOk()->assertSee('Kiêm thêm vai trò');
        foreach (['business_admin', 'system_admin', 'regulator', 'super-admin'] as $role) {
            $this->post(route('backend.users.store'), $form(['system_role' => 'individual', 'extra_roles' => [$role]]))->assertForbidden();
        }
        $this->post(route('backend.users.store'), $form(['system_role' => 'individual', 'extra_roles' => ['assessor'], 'organization_id' => $this->unit(\App\Console\Commands\SeedCoreTwin::AGENCY)->id]))->assertForbidden();
        $this->post(route('backend.users.store'), $form(['system_role' => 'individual', 'extra_roles' => ['assessor'], 'organization_id' => '']))->assertSessionHasErrors('extra_roles');
        $this->assertDatabaseMissing('users', ['email' => 'kiem.vai.thu@gmail.com']);

        $this->post(route('backend.users.store'), $form(['system_role' => 'org_manager', 'extra_roles' => ['individual', 'assessor']]))->assertSessionHasNoErrors();
        $user = User::where('email', 'kiem.vai.thu@gmail.com')->sole();
        $this->assertSame(['org_manager', 'assessor', 'individual'], SystemRoles::of($user));
        $this->get(route('backend.users.edit', $user))->assertOk();
        $edit = ['password' => '', 'password_confirmation' => ''];
        $this->put(route('backend.users.update', $user), $form(['system_role' => 'org_manager', 'extra_roles' => ['assessor'], ...$edit]))->assertSessionHasNoErrors();
        $this->assertSame(['org_manager', 'assessor'], SystemRoles::of($user->fresh()));

        // Người đang giữ vai cao hơn ở bất kỳ vị trí nào trong danh sách vai thì quản lý đơn vị không sửa được.
        SystemRoles::sync($user, ['org_manager', 'business_admin']);
        $this->put(route('backend.users.update', $user), $form(['system_role' => 'individual', ...$edit]))->assertForbidden();

        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        TenantContext::flush();
        $this->actingAs($admin)->post(route('backend.users.store'), $form(['email' => 'kiem.vai.hai@gmail.com', 'system_role' => 'regulator', 'extra_roles' => ['assessor']]))->assertSessionHasErrors('extra_roles');
    }

    // ── P0-4 ──────────────────────────────────────────────────────────

    public function test_log_rows_of_no_unit_or_other_units_never_reach_a_unit_reader(): void
    {
        $own   = $this->unit();
        $other = $this->unit(\App\Console\Commands\SeedCoreTwin::AGENCY);
        $row   = function (?string $unit, string $text) {
            return DB::table('activity_log')->insertGetId(['log_name' => 'thu', 'description' => $text, 'action' => 'thu.nhat_ky', 'module' => 'thu', 'result' => 'allowed', 'organization_id' => $unit,
                'created_at' => now()->addMinute(), 'updated_at' => now()->addMinute()]);
        };
        $ids = ['own' => $row($own->id, 'DONG-CUA-MINH'), 'null' => $row(null, 'DONG-KHONG-DON-VI'), 'other' => $row($other->id, 'DONG-DON-VI-KHAC')];

        $reader = $this->user('quan-ly-1');
        setPermissionsTeamId($own->id);
        SystemRoles::sync($reader, ['org_manager', 'business_admin']);
        $this->as('quan-ly-1')->get(route('backend.dashboard'))->assertOk()->assertSee('Hoạt động gần đây')->assertSee('DONG-CUA-MINH')->assertDontSee('DONG-KHONG-DON-VI')->assertDontSee('DONG-DON-VI-KHAC');
        $this->getJson(route('backend.api.activitylog.index', ['size' => 100]))->assertOk()->assertSee('DONG-CUA-MINH')->assertDontSee('DONG-KHONG-DON-VI')->assertDontSee('DONG-DON-VI-KHAC');
        $this->get(route('activitylog.show', $ids['own']))->assertOk();
        $this->get(route('activitylog.show', $ids['null']))->assertNotFound();
        $this->get(route('activitylog.show', $ids['other']))->assertNotFound();
        $this->assertSame(0, ActivityLog::readableBy($reader->fresh())->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', '!=', $own->id))->count());
        $this->getJson(route('backend.api.activitylog.stats'))->assertOk();
        $this->getJson(route('backend.api.activitylog.meta'))->assertOk();

        // File xuất: chỉ dòng của đơn vị, chỉ người xuất tải được.
        Storage::fake('local');
        $key = $this->postJson(route('activitylog.export'), [])->assertSuccessful()->json('key') ?? $this->fail('Không có mã tải.');
        $path = \Illuminate\Support\Facades\Cache::get("actlog:export:{$key}");
        $text = collect((new \Rap2hpoutre\FastExcel\FastExcel)->import($path))->pluck('Mô tả');
        $this->assertTrue($text->contains('DONG-CUA-MINH'));
        $this->assertFalse($text->contains('DONG-KHONG-DON-VI') || $text->contains('DONG-DON-VI-KHAC'));
        $this->get(route('activitylog.export.download', $key))->assertOk();
        \Illuminate\Support\Facades\Cache::put("actlog:export-owner:{$key}", 0);
        $this->get(route('activitylog.export.download', $key))->assertNotFound(); // mã của người khác
        @unlink($path);
        $this->as('P01')->get(route('activitylog.export.download', $key))->assertForbidden();

        foreach (['P01', 'chuyen-gia'] as $someone) {
            $this->as($someone)->get(route('backend.dashboard'))->assertOk()->assertDontSee('Hoạt động gần đây')->assertDontSee('DONG-');
            $this->getJson(route('backend.api.activitylog.index'))->assertForbidden();
            $this->assertSame(0, ActivityLog::readableBy($this->user($someone))->count());
        }
    }

    // ── P0-6 ──────────────────────────────────────────────────────────

    public function test_dangerous_or_disguised_files_are_refused(): void
    {
        Storage::fake('local');
        $send = fn (UploadedFile $file) => $this->post(route('backend.evidences.store'), ['organization_id' => $this->unit()->id, 'title' => 'Thử tệp', 'description' => 'Cho thấy việc đã làm', 'evidence_category' => 'log',
            'source_category' => 'self_declared', 'files' => [$file]]);
        $make = fn (string $name, string $content) => UploadedFile::fake()->createWithContent($name, $content);
        $docx = function (bool $macro) {
            $path = tempnam(sys_get_temp_dir(), 'docx');
            $zip  = new ZipArchive();
            $zip->open($path, ZipArchive::OVERWRITE);
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships/>');
            $zip->addFromString('word/document.xml', '<?xml version="1.0"?><document/>');
            $macro && $zip->addFromString('word/vbaProject.bin', 'x');
            $zip->close();

            return tap(file_get_contents($path), fn () => unlink($path));
        };
        $this->as('P01');
        $bad = [
            ['a.php', '<?php echo 1;'], ['a.html', '<html><script>1</script></html>'], ['a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'], ['a.js', 'alert(1)'],
            ['a.pdf', '<?php echo 1;'], ['a.pdf', '<html><script>1</script></html>'], ['a.png', '<svg xmlns="http://www.w3.org/2000/svg"/>'], ['a.pdf', "MZ\x90\x00" . str_repeat("\x00", 200)],
            ['a.php.pdf', self::PDF], ['a.SVG.pdf', self::PDF], ['a.png', self::PDF], ['khongduoi', self::PDF], ['a.docx', $docx(true)],
        ];
        foreach ($bad as [$name, $content]) {
            $send($make($name, $content))->assertSessionHasErrors('files.0');
        }
        $send(UploadedFile::fake()->create('a.pdf', 51201, 'application/pdf'))->assertSessionHasErrors('files.0');
        $this->assertSame(0, Evidence::where('title', 'Thử tệp')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        $send($make('b.docx', $docx(false)))->assertSessionHasNoErrors();
        $send($make('Báo cáo.pdf', self::PDF))->assertSessionHasNoErrors();
        $evidence = Evidence::where('title', 'Thử tệp')->whereHas('files', fn ($q) => $q->where('original_file_name', 'Báo cáo.pdf'))->sole();
        $file     = $evidence->files()->sole();
        $this->assertMatchesRegularExpression('#/[0-9a-f-]{36}\.pdf$#', $file->file_path);
        $this->assertStringNotContainsString(public_path(), config('filesystems.disks.local.root'));
        $this->assertFalse(Route::has('storage.local'));

        $download = $this->get(route('backend.evidences.files.download', [$evidence, $file]))->assertOk();
        $this->assertStringStartsWith('attachment', $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->get(route('backend.evidences.show', $evidence))->assertSee('Chưa quét virus tự động')->assertDontSee('Đã xác thực an toàn');
        $this->as('P02')->get(route('backend.evidences.files.download', [$evidence, $file]))->assertForbidden();
    }

    public function test_reply_to_a_question_checks_the_file_too(): void
    {
        $rules = \Modules\Evidence\Data\ReplyClarificationRequestData::rules();
        $this->assertTrue(Validator::make(['file' => UploadedFile::fake()->createWithContent('a.pdf', '<?php echo 1;')], $rules)->fails());
        $this->assertFalse(Validator::make(['file' => UploadedFile::fake()->createWithContent('a.pdf', self::PDF)], $rules)->fails());
    }

    // ── P1-1, P0-5 ────────────────────────────────────────────────────

    public function test_errors_and_error_pages_speak_vietnamese(): void
    {
        $this->assertSame('vi', config('app.locale'));
        $this->assertStringContainsString('bắt buộc', Validator::make([], ['title' => 'required'])->errors()->first());

        $this->as('P01')->get(route('backend.users.index'))->assertForbidden()->assertSee('Bạn không có quyền xem trang này')->assertSee('Quay về trang chủ')->assertDontSee('unauthorized');
        $this->from(route('backend.dashboard'))->get('/dashboard/khong-co-trang-nay')->assertNotFound()->assertSee('Không tìm thấy trang')->assertSee('Trang trước');
        $this->get('/dashboard/khong-co-trang-nay', ['referer' => 'https://ngoai.example/x'])->assertDontSee('ngoai.example');
        foreach ([419 => 'Phiên làm việc đã hết hạn', 500 => 'Hệ thống gặp lỗi'] as $code => $title) {
            $this->assertStringContainsString($title, view("errors.{$code}", ['exception' => new \Exception('secret table users')])->render());
            $this->assertStringNotContainsString('secret', view("errors.{$code}", ['exception' => new \Exception('secret table users')])->render());
        }
    }

    public function test_province_comes_from_configuration(): void
    {
        $this->assertStringNotContainsString("'25'", file_get_contents(config_path('reporting.php')));
        $period = \App\Models\ReportingPeriod::firstOrFail();
        $this->assertSame(Ward::where('province_code', '25')->where('is_active', true)->count(), app(CollectionProgress::class)->wards($period)->count());

        config(['reporting.province_code' => null]);
        $this->assertCount(0, app(CollectionProgress::class)->wards($period));
        $this->actingAs(User::where('email', 'super-admin@system.local')->firstOrFail());
        $this->get(route('backend.collection-progress.index'))->assertOk();
        $this->get(route('backend.users.create'))->assertOk();
        $this->assertNull(Ward::provinceProblem(null, null));
    }

    public function test_login_is_throttled_and_production_wants_longer_passwords(): void
    {
        TenantContext::flush();
        $try = fn () => $this->post('/login', ['email' => 'mau-khong-co@demo.test', 'password' => 'Sai123456']);
        $codes = array_map(fn () => $try()->getStatusCode(), range(1, 7));
        $this->assertSame(429, end($codes));

        $ok = fn (string $password) => Validator::make(['password' => $password], ['password' => Password::default()])->passes();
        $this->assertSame([true, false, false], [$ok('Matkhau1'), $ok('matkhau1'), $ok('Mk1')]);
        $this->app['env'] = 'production';
        $this->assertSame([false, true], [$ok('Matkhau1'), $ok('Matkhaudai123')]);
    }
}
