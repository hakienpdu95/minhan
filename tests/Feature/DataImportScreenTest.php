<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\ImportType;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Services\Import\WebImport;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Nạp CSV trên web: xem trước, ghi, lịch sử, phạm vi. Chạy trên DB dev, chỉ rollback bằng transaction. */
class DataImportScreenTest extends TestCase
{
    use DatabaseTransactions;

    private const DEMAND = "tax_code,job_category_code,ward_code,quantity\n";

    private const LABOR = "national_id,birth_year,employment_status,formality,is_grassroots_official,is_disabled,job_category_code,ward_code\n";

    private Organization $org;

    private Organization $other;

    private ReportingPeriod $period;

    private array $wards;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->org    = Organization::where('slug', 'demo')->firstOrFail();
        $this->other  = Organization::where('id', '!=', $this->org->id)->where('is_system', false)->firstOrFail();
        DB::table('organizations')->where('id', $this->org->id)->update(['tax_code' => '9999999999']);
        DB::table('organizations')->where('id', $this->other->id)->update(['tax_code' => '8888888888']);
        $this->period = ReportingPeriod::create(['code' => 'TEST-CSV', 'name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'])->refresh();
        $this->wards  = Ward::where('province_code', '25')->where('is_active', true)->orderBy('ward_code')->limit(2)->pluck('ward_code')->all();
    }

    private function user(string $role, array $wards = [], ?Organization $org = null): User
    {
        $org ??= $this->org;
        $user  = User::create(['name' => $role, 'email' => uniqid() . '@example.test', 'password' => 'x', 'organization_id' => $org->id, 'email_verified_at' => now()]);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($org->id);
        $user->assignRole($role);
        $user->wards()->sync($wards);

        return $user->fresh();
    }

    private function person(string $number, ?string $ward = null, array $extra = []): Person
    {
        $person = Person::create(['full_name' => "Người {$number}"]);
        Consent::grant($person, $this->org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile, DataCategory::Disability], 'v1', "P-{$number}");
        PersonIdentifier::register($person, $number);
        $ward && LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'birth_year' => 1990, 'ward_code' => $ward, 'source_id' => DataSource::where('code', 'KHAO-SAT')->value('id'), ...$extra]);

        return $person;
    }

    private function url(ImportType $type, string $action, ...$rest): string
    {
        return route("backend.data-imports.{$type->value}.{$action}", ...$rest);
    }

    private function upload(ImportType $type, string $csv, array $extra = [], string $name = 'so-lieu.csv'): TestResponse
    {
        return $this->post($this->url($type, 'store'), ['period_id' => $this->period->id, 'cutoff_date' => '2027-06-30', 'file' => UploadedFile::fake()->createWithContent($name, $csv), ...$extra]);
    }

    /** Tải lên, xem trước rồi ghi. */
    private function import(ImportType $type, string $csv, array $extra = []): ImportBatch
    {
        $preview = $this->upload($type, $csv, $extra)->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($preview)->assertOk();
        $done = $this->post($preview . '/commit')->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($done)->assertOk();

        return ImportBatch::findOrFail(basename($done));
    }

    private function counts(ImportBatch $batch): array
    {
        return [$batch->rows_created, $batch->rows_updated, $batch->rows_duplicate, $batch->rows_error];
    }

    public function test_preview_writes_nothing_then_commit_writes_valid_rows(): void
    {
        $manager = $this->user('org_manager');
        $type    = ImportType::Demands;
        $csv     = self::DEMAND . "9999999999,2511,{$this->wards[0]},5\n9999999999,2511,00000,5\n8888888888,2511,{$this->wards[1]},7\n";
        $demands = fn () => RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id);

        $this->actingAs($manager)->get($this->url($type, 'index'))->assertOk()->assertSee('9999999999')->assertDontSee('Hồ sơ lao động</a>', false);
        $preview = $this->upload($type, $csv)->headers->get('Location');
        $stored  = Storage::disk('local')->files('imports');
        $this->assertCount(1, $stored);
        $this->assertStringNotContainsString('2511', Storage::disk('local')->get($stored[0])); // file chờ được mã hóa

        $this->get($preview)->assertOk()->assertSee('chưa ghi gì vào hệ thống')->assertSee('Mã xã không có trong danh mục')
            ->assertSee('Mã số thuế không phải của tổ chức bạn')->assertSee('Ghi 1 dòng, bỏ qua 2 dòng lỗi');
        $this->assertSame(0, $demands()->count());
        $this->assertFalse(ImportBatch::where('period_id', $this->period->id)->exists());

        // Người khác không mở, ghi hay hủy được file đang chờ.
        $this->actingAs($this->user('org_manager'));
        $this->get($preview)->assertRedirect($this->url($type, 'index'))->assertSessionHasErrors();
        $this->post($preview . '/commit')->assertSessionHasErrors();
        $this->post($preview . '/discard');
        $this->assertCount(1, Storage::disk('local')->files('imports'));

        $this->actingAs($manager);
        $done = $this->post($preview . '/commit')->assertSessionHasNoErrors()->headers->get('Location');
        $this->get($done)->assertOk()->assertSee('Hoàn tất, có dòng lỗi');
        $row = $demands()->sole();
        $this->assertSame([$this->org->id, 5, $manager->id], [$row->organization_id, $row->quantity, $row->entered_by]);
        $this->assertCount(0, Storage::disk('local')->files('imports'));
        $this->post($preview . '/commit')->assertSessionHasErrors(); // bấm ghi hai lần
        $this->assertSame(1, $demands()->count());

        $batch = ImportBatch::where('period_id', $this->period->id)->sole();
        $this->assertSame([[1, 0, 0, 2], 'so-lieu.csv', $this->org->id, $manager->id], [$this->counts($batch), $batch->file_name, $batch->organization_id, $batch->imported_by]);

        // Nạp trọn file đã sửa, rồi nạp lại đúng file đó.
        $fixed = self::DEMAND . "9999999999,2511,{$this->wards[0]},8\n";
        $this->assertSame([0, 1, 0, 0], $this->counts($this->import($type, $fixed)));
        $again = $this->upload($type, $fixed)->headers->get('Location');
        $this->get($again)->assertOk()->assertSee('đã được nạp trọn vẹn')->assertDontSee('/commit');
        $this->post($again . '/discard')->assertSessionHasNoErrors();
        $this->assertCount(0, Storage::disk('local')->files('imports'));
    }

    public function test_history_is_limited_and_same_file_from_another_organization_is_separate(): void
    {
        $csv = self::DEMAND . "9999999999,2511,{$this->wards[0]},5\n";
        $this->actingAs($this->user('org_manager'));
        $mine = $this->import(ImportType::Demands, $csv);

        $this->actingAs($this->user('org_manager', [], $this->other));
        $this->get($this->url(ImportType::Demands, 'show', $mine))->assertNotFound();
        $this->get($this->url(ImportType::Demands, 'index'))->assertOk()->assertDontSee('so-lieu.csv');
        $this->get($this->upload(ImportType::Demands, $csv)->headers->get('Location'))->assertDontSee('đã được nạp trọn vẹn')->assertSee('Mã số thuế không phải của tổ chức bạn');

        $this->actingAs($this->user('org_manager'))->get($this->url(ImportType::Demands, 'index'))->assertSee('so-lieu.csv');
        // Lô nhu cầu không mở được qua đường dẫn của loại khác.
        $this->actingAs($this->user('business_admin'))->get($this->url(ImportType::Labor, 'show', $mine))->assertNotFound();
    }

    public function test_each_type_needs_its_own_permission_and_template_loads(): void
    {
        $allowed = [
            'org_manager' => ['demands'], 'training_center' => ['offerings', 'equipment'], 'ward_officer' => ['labor'],
            'business_admin' => ['demands', 'offerings', 'equipment', 'labor'], 'labor_department' => [], 'regulator' => [], 'individual' => [],
        ];
        foreach ($allowed as $role => $types) {
            $this->actingAs($this->user($role, $role === 'ward_officer' ? $this->wards : []));
            $home = $this->get(route('backend.data-imports.index'));
            $types ? $home->assertRedirect(route("backend.data-imports.{$types[0]}.index")) : $home->assertForbidden();
            foreach (ImportType::cases() as $type) {
                $ok = in_array($type->value, $types, true) ? 200 : 403;
                $this->get($this->url($type, 'index'))->assertStatus($ok);
                $this->get($this->url($type, 'template'))->assertStatus($ok);
                $ok === 403 && $this->upload($type, 'x')->assertForbidden();
            }
        }
        foreach (ImportType::cases() as $type) {
            [$columns, $optional] = $type->columns();
            $this->assertEqualsCanonicalizing([...$columns, ...$optional], array_keys($type->guide()));
            $header = str_getcsv(preg_replace('/^\xEF\xBB\xBF/', '', trim(file(base_path('docs/mau-nap-csv/' . $type->template()))[0])), escape: '');
            $this->assertEqualsCanonicalizing([...$columns, ...$optional], $header);
        }
    }

    public function test_training_files_and_excel_semicolons(): void
    {
        $this->actingAs($this->user('training_center'));
        $this->assertSame([1, 0, 0, 0], $this->counts($this->import(ImportType::Offerings, "\xEF\xBB\xBFtax_code;education_level;major_code;enrollment_quota\r\n9999999999;college;480201;60\r\n")));
        $this->assertSame([1, 0, 0, 1], $this->counts($this->import(ImportType::Equipment, "tax_code,name,quantity\n9999999999,Máy tiện,4\n8888888888,Máy tiện,4\n")));
        $this->assertSame([60], TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->pluck('enrollment_quota')->all());
        $this->assertSame([$this->org->id], TrainingEquipment::withoutTenant()->where('period_id', $this->period->id)->pluck('organization_id')->all());
    }

    public function test_labor_file_keeps_the_real_data_gate_and_ward_limits(): void
    {
        $this->person('999977770001');
        $this->person('999977770002', $this->wards[1]);
        $this->person('999977770003', $this->wards[0]);
        $this->person('999977770004');
        $type = ImportType::Labor;

        $this->actingAs($officer = $this->user('ward_officer', [$this->wards[0]]));
        foreach (['025099000001', '25099000001'] as $real) { // số thật bị chặn trước khi lưu tạm, kể cả khi Excel làm mất số 0
            $this->upload($type, self::LABOR . "{$real},1990,,,,,,{$this->wards[0]}\n")->assertSessionHasErrors();
        }
        $this->assertCount(0, Storage::disk('local')->files('imports'));

        $rows = ["999977770001,1991,,,,,,{$this->wards[0]}", "999977770002,1992,,,,,,{$this->wards[0]}", '999977770003,1993,,,,,,', '999977770004,1994,,,,,,', '999977770009,1994,,,,,,' . $this->wards[0]];
        $batch = $this->import($type, self::LABOR . implode("\n", $rows) . "\n");
        $this->assertSame([1, 1, 0, 3], $this->counts($batch));
        $this->assertSame([3, 5, 6], array_column($batch->errors, 'line'));
        $this->assertSame(1990, LaborProfile::where('period_id', $this->period->id)->where('ward_code', $this->wards[1])->sole()->birth_year);
        $this->assertStringNotContainsString('99997777', json_encode($batch->getAttributes()));

        // Cán bộ khác, dù cùng tổ chức, không thấy lô này; quản trị nghiệp vụ của tổ chức thì thấy.
        $this->actingAs($this->user('ward_officer', [$this->wards[1]]))->get($this->url($type, 'show', $batch))->assertNotFound();
        $this->actingAs($this->user('business_admin'))->get($this->url($type, 'show', $batch))->assertOk();
        // Thu hồi địa bàn giữa hai bước thì không ghi được nữa.
        $this->actingAs($officer);
        $preview = $this->upload($type, self::LABOR . "999977770003,1980,,,,,,\n")->headers->get('Location');
        $officer->wards()->sync([]);
        $this->post($preview . '/commit')->assertSessionHasErrors();
        $this->assertSame(1993, LaborProfile::where('period_id', $this->period->id)->where('birth_year', 1993)->sole()->birth_year);
    }

    public function test_preview_does_not_reveal_stored_disability(): void
    {
        $this->person('999977770001', $this->wards[0], ['is_disabled' => true]);
        $this->actingAs($this->user('ward_officer', [$this->wards[0]]));
        $seen = [];
        foreach (['1', '0'] as $guess) {
            $html   = $this->get($this->upload(ImportType::Labor, self::LABOR . "999977770001,,,,,{$guess},,\n")->headers->get('Location'))->assertOk()->getContent();
            $seen[] = preg_replace('/[0-9a-f-]{36}|name="_token"[^>]*>|csrf-token[^>]*>|\s+/', '', strstr($html, 'Xem trước: '));
        }
        $this->assertSame($seen[0], $seen[1]);
    }

    public function test_bad_files_locked_period_and_expiry(): void
    {
        $this->actingAs($this->user('org_manager'));
        $type = ImportType::Demands;
        $row  = "9999999999,2511,{$this->wards[0]},5\n";
        $this->upload($type, self::DEMAND . $row, [], 'a.xlsx')->assertSessionHasErrors('file');
        foreach ([self::DEMAND, "tax_code,quantity\n1,2\n", self::DEMAND . "9999999999,\xC3\x28,1,5\n", self::DEMAND . str_repeat($row, WebImport::MAX_ROWS + 1)] as $bad) {
            $this->upload($type, $bad)->assertRedirect($this->url($type, 'index'))->assertSessionHasErrors();
        }
        $this->assertCount(0, Storage::disk('local')->files('imports'));

        $preview = $this->upload($type, self::DEMAND . $row)->headers->get('Location');
        DB::table('reporting_periods')->where('id', $this->period->id)->update(['status' => 'cho_duyet']);
        $this->post($preview . '/commit')->assertSessionHasErrors();
        $this->upload($type, self::DEMAND . $row)->assertSessionHasErrors();
        DB::table('reporting_periods')->where('id', $this->period->id)->update(['status' => 'nhap']);

        $this->travel(WebImport::TTL_MINUTES + 1)->minutes();
        $this->get($preview)->assertSessionHasErrors();
        app(WebImport::class)->purge();
        $this->assertCount(0, Storage::disk('local')->files('imports'));
        $this->assertSame(0, RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->count());

        DB::table('organizations')->where('id', $this->org->id)->update(['tax_code' => null]);
        $this->get($this->url($type, 'index'))->assertOk()->assertSee('chưa có mã số thuế');
        $this->upload($type, self::DEMAND . $row)->assertSessionHasErrors();
    }

    public function test_super_admin_loads_for_any_organization(): void
    {
        $admin = User::role('super-admin')->first() ?? User::whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin);
        $batch = $this->import(ImportType::Demands, self::DEMAND . "9999999999,2511,{$this->wards[0]},5\n8888888888,2511,{$this->wards[0]},6\n");
        $this->assertSame([[2, 0, 0, 0], null], [$this->counts($batch), $batch->organization_id]);

        // Trang hồ sơ lao động đòi lý do truy cập trước.
        $this->get($this->url(ImportType::Labor, 'index'))->assertRedirect(route('break-glass.create'));
        $this->person('999977770001');
        $this->withSession(['break_glass_reason' => 'T', 'break_glass_expires_at' => now()->addHour()->toISOString()]);
        $csv = self::LABOR . "999977770001,1991,,,,,,\n";
        $this->upload(ImportType::Labor, $csv)->assertSessionHasErrors('organization_id');
        $this->assertSame([1, 0, 0, 0], $this->counts($this->import(ImportType::Labor, $csv, ['organization_id' => $this->org->id])));
    }
}
