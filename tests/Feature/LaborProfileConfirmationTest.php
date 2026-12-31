<?php

namespace Tests\Feature;

use App\Enums\AreaClassificationType;
use App\Enums\LaborProfileStatus;
use App\Models\AreaClassification;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\LaborProfileConfirmer;
use App\Services\SupplyDemandReport;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Xác nhận hồ sơ, chép từ kỳ trước, bản chụp địa bàn và tay nghề. */
class LaborProfileConfirmationTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private ReportingPeriod $period;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period  = $this->period();
        $this->officer = $this->account('ward_officer', ['04792']);
    }

    public function test_only_confirmed_profiles_count_and_edits_need_a_new_confirmation(): void
    {
        $profile = $this->profile($this->worker('999933330001'), $this->period);
        $total   = fn () => LaborProfile::counted(null)->where('period_id', $this->period->id)->count();
        $this->assertSame([LaborProfileStatus::Pending, 0], [$profile->fresh()->status, $total()]);

        $this->actingAs($this->officer)->post(route('backend.labor-profiles.confirm', $profile))->assertSessionHasNoErrors();
        $this->assertSame([LaborProfileStatus::Confirmed, 1], [$profile->fresh()->status, $total()]);
        $this->assertSame('individual', $this->logged('labor_profile.confirmed', 'confirmation_mode', $profile->id));
        $this->get(route('backend.labor-profiles.index', ['period' => $this->period->id]))->assertOk()->assertSee('Đã xác nhận: 1 / Tổng đã nhập: 1 (0 chờ xác nhận)');

        $this->put(route('backend.labor-profiles.update', $profile), ['birth_year' => 1991, 'ward_code' => '04792'])->assertSessionHasNoErrors();
        $this->assertSame([LaborProfileStatus::Pending, 0], [$profile->fresh()->status, $total()]);
        // Người vừa sửa không tự xác nhận được, kể cả ở CSDL.
        $this->post(route('backend.labor-profiles.confirm', $profile))->assertSessionHasErrors();
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('labor_profiles')->where('id', $profile->id)->update(['status' => 'da_xac_nhan', 'confirmed_by' => $this->officer->id, 'confirmed_at' => now()]);
    }

    public function test_bulk_confirmation_skips_incomplete_unusual_and_own_rows(): void
    {
        $clean   = $this->profile($this->worker('999933330011'), $this->period);
        $missing = $this->profile($this->worker('999933330012'), $this->period, ['qualification_level' => null]);
        $odd     = $this->profile($this->worker('999933330013'), $this->period, ['birth_year' => 2005, 'trade_experience_years' => 20]);
        $own     = $this->profile($this->worker('999933330014'), $this->period, ['entered_by' => $this->officer->id]);
        $outside = $this->profile($this->worker('999933330015'), $this->period, ['ward_code' => '04795']);

        $this->actingAs($this->officer);
        $post = fn (string $unit) => $this->post(route('backend.labor-profiles.confirm-many'), ['period_id' => $this->period->id, 'unit' => $unit]);
        $post('04792')->assertSessionHas('success', fn ($text) => str_contains($text, 'Đã xác nhận 1 hồ sơ') && str_contains($text, '1 hồ sơ thiếu thông tin') && str_contains($text, '1 hồ sơ có điểm bất thường') && str_contains($text, '1 hồ sơ do chính bạn nhập'));
        $post('04795'); // ngoài địa bàn: không đụng tới
        $this->assertSame([$clean->id], LaborProfile::whereIn('id', [$clean->id, $missing->id, $odd->id, $own->id, $outside->id])->where('status', 'da_xac_nhan')->pluck('id')->all());
        $this->assertSame('bulk', $this->logged('labor_profile.confirmed', 'confirmation_mode', $clean->id));
        $this->get(route('backend.labor-profiles.show', $odd))->assertOk()->assertSee('trước 15 tuổi');
        $this->get(route('backend.labor-profiles.show', $missing))->assertOk()->assertSee('Chưa xác nhận được, còn thiếu')->assertDontSee('Xác nhận hồ sơ</button>', false);

        $this->actingAs($this->demo('regulator'))->post(route('backend.labor-profiles.confirm', $missing))->assertForbidden();
    }

    public function test_carrying_twice_makes_no_duplicates_and_needs_review(): void
    {
        $old = $this->period('TEST-VH-TRUOC', 2030);
        foreach (['999933330021', '999933330022'] as $number) {
            $this->confirmed($this->profile($this->worker($number), $old, ['qualification_level' => 'untrained', 'is_skilled_uncertified' => true]));
        }
        $this->profile($this->worker('999933330023'), $old); // chưa xác nhận thì không chép

        $this->actingAs($this->officer)->get(route('backend.labor-profiles.index', ['period' => $this->period->id]))->assertOk()->assertSee('2 người có hồ sơ ở');
        $carry = fn () => $this->post(route('backend.labor-profiles.carry'), ['period_id' => $this->period->id])->assertSessionHasNoErrors();
        $carry();
        $carry();
        $rows = LaborProfile::where('period_id', $this->period->id)->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame([LaborProfileStatus::Pending, null, true], [$row->status, $row->trade_experience_years, $row->is_skilled_uncertified]);
            $this->assertNotNull($row->carried_from_id);
        }
        $this->get(route('backend.labor-profiles.show', $rows[0]))->assertOk()->assertSee('Chép từ kỳ trước')->assertSee('Cần rà lại');

        // Hồ sơ gốc mất đi thì bản chép vẫn còn.
        DB::table('labor_profiles')->where('id', $rows[0]->carried_from_id)->delete();
        $this->assertNull($rows[0]->fresh()->carried_from_id);
    }

    public function test_area_type_is_a_snapshot(): void
    {
        $locked  = $this->period('TEST-VH-CHOT', 2030);
        $profile = $this->confirmed($this->profile($this->worker('999933330031'), $locked));
        $was     = $profile->area_type->value;
        $this->lockPeriod($locked);

        $now = $was === 'urban' ? 'rural' : 'urban';
        AreaClassification::where('ward_code', '04792')->where('type', AreaClassificationType::UrbanRural)->update(['value' => $now]);
        $this->assertSame($was, $profile->fresh()->area_type->value);
        $this->assertSame($now, $this->profile($this->worker('999933330032'), $this->period)->area_type->value);
    }

    public function test_skilled_without_certificate_stays_apart_from_certified(): void
    {
        $many = fn (int $from, int $count, array $data) => array_map(fn ($i) => $this->confirmed($this->profile($this->worker(sprintf('99993334%04d', $from + $i)), $this->period, $data)), range(1, $count));
        $many(0, 10, ['qualification_level' => 'college', 'trade_experience_years' => 20]);
        $many(20, 10, ['qualification_level' => 'untrained', 'is_skilled_uncertified' => true, 'trade_experience_years' => 8]);
        $many(40, 10, ['qualification_level' => 'untrained', 'is_skilled_uncertified' => true, 'trade_experience_years' => 1]);

        $report = app(SupplyDemandReport::class)->forPeriod($this->period, null);
        $this->assertSame([10, 20, 33.3], [$report['profile']['qualification']['college'], $report['profile']['qualification']['untrained'], $report['certified_rate']]);
        $this->assertSame([10, 20], [$report['profile']['skilled']['yes'], $report['profile']['skilled']['no']]);

        try {
            app(LaborProfileConfirmer::class)->confirm($this->profile($this->worker('999933339999'), $this->period, ['trade_experience_years' => 60]), $this->officer);
            $this->fail('Thâm niên quá tuổi phải bị chặn');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }
}
