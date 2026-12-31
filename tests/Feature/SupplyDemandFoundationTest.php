<?php

namespace Tests\Feature;

use App\Enums\ImportBatchStatus;
use App\Enums\IndicatorCalculation;
use App\Enums\RecruitmentDemandStatus as DemandStatus;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\Indicator;
use App\Models\IndicatorValue;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Services\Import\ImportBatchRunner;
use App\Services\Import\RecruitmentDemandImporter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class SupplyDemandFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private DataSource $source;

    private array $wards;

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->period = ReportingPeriod::create(['code' => 'TEST-B3', 'name' => 'B3', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $this->source = $this->source('TEST-SRC');
        $this->wards  = Ward::where('province_code', '25')->orderBy('ward_code')->limit(2)->pluck('ward_code')->all();
        foreach (['0000000035', '0000000043'] as $tax) {
            Organization::forceCreate(['name' => "DN {$tax}", 'slug' => "dn-{$tax}", 'status' => 'active', 'tax_code' => $tax]);
        }
    }

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    private function source(string $code): DataSource
    {
        return DataSource::create(['code' => $code, 'name' => $code, 'source_type' => 'mock']);
    }

    private function csv(array $rows, string $header = 'tax_code,job_category_code,ward_code,quantity'): string
    {
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "\xEF\xBB\xBF" . implode("\n", [$header, ...$rows]) . "\n");

        return $path;
    }

    private function import(string $path, ?DataSource $source = null): ImportBatch
    {
        return app(RecruitmentDemandImporter::class)
            ->import($source ?? $this->source, $this->period, $path, Carbon::parse('2027-06-30'));
    }

    private function counts(ImportBatch $b): array
    {
        return [$b->rows_received, $b->rows_created, $b->rows_updated, $b->rows_duplicate, $b->rows_error];
    }

    private function demands()
    {
        return RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id);
    }

    private function assertDenied(callable $action, string $exception = DomainException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exception, $e, $e->getMessage());

            return;
        }
        $this->fail('Thao tác đáng lẽ phải bị chặn.');
    }

    public function test_reimport_never_creates_duplicate_rows(): void
    {
        [$w1, $w2] = $this->wards;
        $file = $this->csv(["0000000035,2152,{$w1},10", "0000000035,2152,{$w2},5"]);

        $first = $this->import($file);
        $this->assertSame(ImportBatchStatus::Completed, $first->status);
        $this->assertSame([2, 2, 0, 0, 0], $this->counts($first));
        $this->assertSame(hash_file('sha256', $file), $first->checksum);

        // Cùng nội dung, kể cả khi đổi tên file: trả lại đúng lô cũ.
        $this->assertTrue($this->import($this->csv(["0000000035,2152,{$w1},10", "0000000035,2152,{$w2},5"]))->is($first));

        // File mới chồng lên file cũ: 1 trùng, 1 cập nhật, 1 mới.
        $second = $this->import($this->csv(["0000000035,2152,{$w1},10", "0000000035,2152,{$w2},8", "0000000043,2152,{$w1},3"]));
        $this->assertSame([3, 1, 1, 1, 0], $this->counts($second));
        $this->assertSame(3, $this->demands()->count());
        $this->assertEquals(21, $this->demands()->sum('quantity'));
        $this->assertSame(2, ImportBatch::where('period_id', $this->period->id)->count());
    }

    public function test_bad_rows_are_counted_and_do_not_block_good_rows(): void
    {
        [$w1] = $this->wards;
        $file = $this->csv([
            "0000000035,2152,{$w1},10", "8888888888,2152,{$w1},1", "0000000035,215,{$w1},1", '0000000035,2152,4792,1',
            "0000000043,2152,{$w1},0", "0000000043,2152,{$w1},1.5", "0000000035,2152,{$w1},11",
        ]);
        $batch = $this->import($file);

        $this->assertSame(ImportBatchStatus::CompletedWithErrors, $batch->status);
        $this->assertSame([7, 1, 0, 0, 6], $this->counts($batch));
        $this->assertSame([3, 4, 5, 6, 7, 8], array_column($batch->errors, 'line'));
        $this->assertStringNotContainsString('8888888888', json_encode($batch->errors));

        // Sửa danh mục xong thì chạy lại chính file đó được, vẫn trên một lô.
        Organization::forceCreate(['name' => 'Mới', 'slug' => 'dn-moi-test', 'status' => 'active', 'tax_code' => '8888888888']);
        $retry = $this->import($file);
        $this->assertTrue($retry->is($batch));
        $this->assertSame([7, 1, 0, 1, 5], $this->counts($retry));
    }

    public function test_unexpected_failure_rolls_back_every_row(): void
    {
        $runner = app(ImportBatchRunner::class);
        $file   = $this->csv(['a', 'b'], 'x');
        $run    = fn (callable $handler) => $runner->run($this->source, 'test', null, $file, now(), ['x'], $handler);

        $this->assertDenied(fn () => $run(function (array $row) {
            if ($row['x'] === 'b') {
                throw new RuntimeException('bí mật');
            }
            $this->source('TEST-ROLLBACK');

            return \App\Enums\ImportRowResult::Created;
        }), RuntimeException::class);

        $this->assertFalse(DataSource::where('code', 'TEST-ROLLBACK')->exists());
        $batch = ImportBatch::where('dataset', 'test')->firstOrFail();
        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
        $this->assertStringNotContainsString('bí mật', json_encode($batch->errors, JSON_UNESCAPED_UNICODE));

        $this->assertSame(ImportBatchStatus::Completed, $run(fn () => \App\Enums\ImportRowResult::Duplicate)->status);
    }

    public function test_file_structure_and_locked_period_are_rejected_before_import(): void
    {
        $this->assertDenied(fn () => $this->import($this->csv(['1,2'], 'tax_code,quantity')));
        $this->assertDenied(fn () => $this->import($this->csv(['1,2,3'])));

        $this->period->submit(User::firstOrFail());
        $this->assertDenied(fn () => $this->import($this->csv(["0000000035,2152,{$this->wards[0]},1"])));
        $this->assertSame(0, ImportBatch::where('period_id', $this->period->id)->count());
    }

    public function test_confirmed_demand_is_protected(): void
    {
        [$w1] = $this->wards;
        $this->import($this->csv(["0000000035,2152,{$w1},10"]));
        $demand = $this->demands()->firstOrFail();
        $user   = User::firstOrFail();

        $demand->confirm($user);
        $this->assertSame([DemandStatus::Confirmed, $user->id], [$demand->status, $demand->confirmed_by]);
        $this->assertDenied(fn () => $demand->update(['quantity' => 99]));
        $demand->refresh();

        $this->assertSame(1, $this->import($this->csv(["0000000035,2152,{$w1},12"]))->rows_error);
        $this->assertSame(10, $demand->fresh()->quantity);

        $demand->cancel();
        $this->assertNull($demand->confirmed_by);
        $this->assertDenied(fn () => $demand->confirm($user));
        $demand->reopen();

        // Nguồn thứ hai báo khác số: không tự chọn, không cộng dồn.
        $this->assertSame(1, $this->import($this->csv(["0000000035,2152,{$w1},20"]), $this->source('TEST-SRC2'))->rows_error);
        $this->assertSame(1, $this->demands()->count());
    }

    public function test_demands_are_isolated_by_organization(): void
    {
        [$w1] = $this->wards;
        $this->import($this->csv(["0000000035,2152,{$w1},10", "0000000043,2152,{$w1},3"]));

        TenantContext::flush();
        $this->assertSame(0, RecruitmentDemand::where('period_id', $this->period->id)->count());
    }

    public function test_database_checks(): void
    {
        $row = [
            'id' => (string) Str::uuid(), 'organization_id' => Organization::where('tax_code', '0000000035')->value('id'),
            'job_category_id' => DB::table('job_categories')->where('code', '2152')->value('id'), 'ward_code' => $this->wards[0],
            'period_id' => $this->period->id, 'data_source_id' => $this->source->id, 'quantity' => 5,
        ];
        $this->assertDenied(fn () => DB::table('recruitment_demands')->insert([...$row, 'quantity' => 0]), QueryException::class);
        $this->assertDenied(fn () => DB::table('recruitment_demands')->insert([...$row, 'status' => 'da_xac_nhan']), QueryException::class);
        $this->assertDenied(fn () => DB::table('import_batches')->insert([
            'id' => (string) Str::uuid(), 'data_source_id' => $this->source->id, 'dataset' => 'x', 'file_name' => 'x', 'checksum' => 'x',
            'idempotency_key' => 'x', 'cutoff_date' => '2027-01-01', 'status' => 'completed', 'rows_received' => 5,
        ]), QueryException::class);
    }

    public function test_dictionary_has_31_indicators_and_none_has_an_invented_formula(): void
    {
        $this->artisan('import:indicators')->assertSuccessful()->run();

        $hpi = Indicator::where('code', 'like', 'HPI%')->orderBy('code')->get();
        $this->assertSame(array_map(fn ($i) => sprintf('HPI%02d', $i), range(1, 31)), $hpi->pluck('code')->all());
        $this->assertSame([5, 9, 5, 3, 3, 6], array_values($hpi->countBy('group_name')->all()));
        $this->assertTrue($hpi->where('code', 'HPI31')->first()->formula_approved_basis === null);
    }

    public function test_indicator_value_needs_an_approved_formula(): void
    {
        $indicator = Indicator::create(['code' => 'TEST01', 'name' => 'Thử', 'group_name' => 'Thử', 'legal_basis' => 'x']);
        $user      = User::where('email', 'regulator@demo.test')->firstOrFail();
        $value     = fn (array $o = []) => IndicatorValue::create([
            'indicator_id' => $indicator->id, 'period_id' => $this->period->id, 'province_code' => '25',
            'numerator' => '1', 'denominator' => '3', 'data_source_id' => $this->source->id, ...$o,
        ]);

        $this->assertDenied($value);
        $this->assertDenied(fn () => $indicator->approveFormula(IndicatorCalculation::Ratio, $user, 'VB thử', 'tử'));
        $indicator->approveFormula(IndicatorCalculation::Ratio, $user, 'VB thử', 'tử', 'mẫu', '100');

        $this->assertDenied(fn () => $value(['denominator' => null]));
        $this->assertDenied(fn () => $value(['denominator' => '0']));
        $saved = $value()->fresh();
        $this->assertSame(['33.3333', 'approved', 'VB thử', $user->id], [$saved->result, $saved->formula_status, $saved->approval_ref, $saved->approved_by]);
        $this->assertDenied($value, QueryException::class);
        $value(['dimension_type' => 'industry_sector', 'dimension_key' => 'C']);

        $this->assertDenied(fn () => $indicator->fresh()->approveFormula(IndicatorCalculation::Absolute, $user, 'VB khác', 'tử'));
        $this->artisan('import:indicators')->assertSuccessful()->run();
        $this->assertSame('VB thử', $indicator->fresh()->formula_approved_basis);
    }
}
