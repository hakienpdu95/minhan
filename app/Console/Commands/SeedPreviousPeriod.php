<?php

namespace App\Console\Commands;

use App\Enums\RecruitmentDemandStatus;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\IndicatorRecorder;
use App\Shared\Tenancy\Models\Organization;
use App\Support\SamplePeriods;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Kỳ giả lập 2026 đã chốt, dựng từ người lao động của LaborMockSeeder, để trang điều hành có hai kỳ mà so sánh. Chỉ dev/test. */
class SeedPreviousPeriod extends Command
{
    private const CODE = 'MOCK-2026';

    private const FROM = 'MOCK-2027';

    protected $signature = 'sample:previous-period {--remove : Gỡ kỳ giả lập này}';

    protected $description = 'Nạp hoặc gỡ kỳ giả lập 2026 đã chốt để so sánh giữa các kỳ';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }

        try {
            $this->option('remove') ? SamplePeriods::unlocked(fn () => DB::transaction(fn () => $this->remove())) : DB::transaction(fn () => $this->seed());
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function seed(): void
    {
        if (ReportingPeriod::where('code', self::CODE)->exists()) {
            $this->info('✓ Đã có kỳ ' . self::CODE . '.');

            return;
        }
        $from   = ReportingPeriod::where('code', self::FROM)->first() ?? throw new DomainException('Chưa có kỳ giả lập. Chạy LaborMockSeeder trước.');
        $source = DataSource::where('code', 'MOCK')->firstOrFail()->id;
        $user   = fn (string $name) => User::where('email', "{$name}@demo.test")->first() ?? throw new DomainException('Chưa có tài khoản demo.');
        [$sender, $approver] = [$user('business_admin'), $user('regulator')];
        $demo   = Organization::where('slug', 'demo')->firstOrFail()->id;
        $period = ReportingPeriod::create(['code' => self::CODE, 'name' => 'Kỳ giả lập 2026 (dữ liệu thử nghiệm)', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'])->refresh();

        // Chỉ lấy người của LaborMockSeeder: người của sample:pilot-positions phải gỡ được riêng.
        $people = LaborProfile::where('period_id', $from->id)->where('source_id', $source)
            ->whereHas('person', fn ($q) => $q->where('full_name', 'like', 'Người giả lập %'))->orderBy('created_at')->orderBy('id')->get();
        foreach ($people as $i => $profile) {
            if ($i % 11 >= 9) {
                continue; // năm trước thu thập được ít hơn
            }
            $copy = $profile->replicate()->fill(['period_id' => $period->id]);
            $copy->save();
            $copy->confirm($approver);
        }
        $base = ['organization_id' => $demo, 'data_source_id' => $source];
        foreach (RecruitmentDemand::withoutTenant()->where($base)->where('period_id', $from->id)->whereDoesntHave('competencies')->where('status', '!=', RecruitmentDemandStatus::Cancelled)->get() as $demand) {
            RecruitmentDemand::create([...$base, 'period_id' => $period->id, 'job_category_id' => $demand->job_category_id, 'ward_code' => $demand->ward_code, 'quantity' => $demand->quantity * 2])->confirm($approver);
        }
        foreach (TrainingOffering::withoutTenant()->where($base)->where('period_id', $from->id)->whereNotNull('job_category_id')->get() as $offering) {
            TrainingOffering::create([...$base, 'period_id' => $period->id, 'academic_major_id' => $offering->academic_major_id, 'job_category_id' => $offering->job_category_id,
                'enrollment_quota' => max(1, (int) $offering->enrollment_quota - 5), 'graduates' => $offering->graduates])->confirm($approver);
        }
        $period->submit($sender);
        $period->approve($approver);
        $this->info("✓ Kỳ {$period->code} đã chốt: {$period->laborProfiles()->count()} hồ sơ giả lập.");
    }

    /** Kỳ đã chốt không xóa được qua model, nên xóa thẳng; chỉ làm khi mọi dòng đều là dữ liệu giả lập. */
    private function remove(): void
    {
        $period = ReportingPeriod::where('code', self::CODE)->first();
        if (! $period) {
            $this->info('✓ Không có kỳ ' . self::CODE . ' để gỡ.');

            return;
        }
        $source  = DataSource::where('code', 'MOCK')->firstOrFail()->id;
        $id      = ['period_id' => $period->id];
        $foreign = LaborProfile::where($id)->where(fn ($q) => $q->where('source_id', '!=', $source)->orWhereNull('source_id'))->exists()
            || TrainingOrder::where($id)->exists() || ImportBatch::where($id)->exists() || TrainingEquipment::withoutTenant()->where($id)->exists()
            || RecruitmentDemand::withoutTenant()->where($id)->where('data_source_id', '!=', $source)->exists()
            || TrainingOffering::withoutTenant()->where($id)->where('data_source_id', '!=', $source)->exists()
            || DB::table('indicator_values')->where($id)->where('data_source_id', '!=', DataSource::where('code', IndicatorRecorder::SOURCE)->value('id'))->exists();
        $foreign && throw new DomainException('Kỳ ' . self::CODE . ' có số liệu hoặc đơn do người dùng thêm, chưa gỡ gì.');

        DB::table('period_correction_items')->whereIn('correction_id', DB::table('period_corrections')->where($id)->select('id'))->delete();
        $snapshots = DB::table('reporting_period_snapshots')->where($id)->pluck('id');
        DB::table('reporting_period_snapshot_values')->whereIn('snapshot_id', $snapshots)->delete();
        foreach (['indicator_values', 'period_corrections', 'period_submissions', 'reporting_period_snapshots', 'labor_profiles', 'recruitment_demands', 'training_offerings'] as $table) {
            DB::table($table)->where($id)->delete();
        }
        DB::table('reporting_periods')->where('id', $period->id)->delete();
        $this->info('✓ Đã gỡ kỳ ' . self::CODE . '.');
    }
}
