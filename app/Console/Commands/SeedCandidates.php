<?php

namespace App\Console\Commands;

use App\Models\AcademicMajor;
use App\Models\Candidate;
use App\Models\CandidateReview;
use App\Models\ForeignLanguageCertificate;
use App\Models\User;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileRequirement;

/** Điều kiện đầu vào và ứng viên giả lập cho vị trí mẫu MAU-01, đủ các trường hợp đạt, thiếu, cần người xem. Chỉ dev/test. */
class SeedCandidates extends Command
{
    private const POSITION = 'MAU-01';

    public const NOTE = 'Điều kiện mẫu, không có giá trị tuyển dụng.';

    protected $signature = 'sample:candidates {--remove : Gỡ điều kiện mẫu và mọi ứng viên của vị trí mẫu}';

    protected $description = 'Nạp hoặc gỡ điều kiện đầu vào và ứng viên giả lập của vị trí mẫu ' . self::POSITION;

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }
        try {
            return DB::transaction(fn () => $this->option('remove') ? $this->remove() : $this->seed());
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function seed(): int
    {
        $profile = $this->profile() ?? throw new DomainException('Chưa có vị trí mẫu. Chạy sample:pilot-positions trước.');
        if ($profile->requirements()->exists()) {
            $this->info('Vị trí mẫu đã có điều kiện, giữ nguyên.');

            return self::SUCCESS;
        }
        $user = User::where('email', 'business_admin@demo.test')->first() ?? throw new DomainException('Chưa có tài khoản demo.');

        $order = 0;
        $need  = function (array $attributes) use ($profile, $user, &$order) {
            return $profile->requirements()->create($attributes + ['order_column' => ++$order, 'note' => self::NOTE, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);
        };
        $degree = $need(['type' => 'education', 'level' => 'mandatory', 'education_level' => 'bachelor', 'academic_major_id' => $this->major('bachelor', '75202')]);
        $need(['type' => 'education', 'level' => 'equivalent', 'alternative_of_id' => $degree->id, 'education_level' => 'bachelor', 'academic_major_id' => $this->major('bachelor', '7480201')]);
        $need(['type' => 'certificate', 'level' => 'mandatory', 'language_certificate_id' => $this->certificate('TIENG_ANH_IELTS')]);
        $need(['type' => 'experience', 'level' => 'preferred', 'job_category_id' => $this->job('2152'), 'min_months' => 24]);
        $need(['type' => 'other', 'level' => 'preferred', 'name' => 'Sẵn sàng làm ca']);

        $electronic = ['type' => 'education', 'education_level' => 'bachelor', 'academic_major_id' => $this->major('bachelor', '7520207'), 'starts_on' => '2022-06-30'];
        $ielts      = ['type' => 'certificate', 'language_certificate_id' => $this->certificate('TIENG_ANH_IELTS'), 'starts_on' => '2026-01-10', 'ends_on' => '2028-01-10'];
        $work       = fn (string $job, string $from, ?string $to = null) => ['type' => 'experience', 'job_category_id' => $this->job($job), 'starts_on' => $from, 'ends_on' => $to];
        $people     = [
            [$electronic, $ielts, $work('2152', '2023-01-01')],
            [['academic_major_id' => $this->major('bachelor', '7480201')] + $electronic, $ielts, $work('2152', '2026-01-01')],
            [$electronic, ['ends_on' => '2026-06-01', 'starts_on' => '2024-06-01'] + $ielts, $work('2512', '2022-08-01')],
            [['type' => 'education', 'education_level' => 'college', 'academic_major_id' => $this->major('college', '520225'), 'starts_on' => '2021-06-30'], ['language_certificate_id' => $this->certificate('TIENG_ANH_TOEFL_IBT')] + $ielts],
            [],
        ];
        foreach ($people as $claims) {
            $candidate = Candidate::register(['role_profile_id' => $profile->id, 'applied_on' => '2026-12-15', 'created_by' => $user->id]);
            $candidate->qualifications()->createMany($claims);
        }
        $this->info('✓ 5 điều kiện và ' . count($people) . ' ứng viên giả lập cho vị trí ' . self::POSITION . '.');

        return self::SUCCESS;
    }

    private function remove(): int
    {
        $profile = $this->profile();
        if ($profile === null) {
            $this->info('Không có dữ liệu để gỡ.');

            return self::SUCCESS;
        }
        $samples = $profile->requirements()->where('note', self::NOTE)->pluck('id');
        if ($profile->requirements()->whereIn('alternative_of_id', $samples)->where(fn ($q) => $q->whereNull('note')->orWhere('note', '!=', self::NOTE))->exists()) {
            throw new DomainException('Có điều kiện tự nhập đang thay cho điều kiện mẫu, chưa gỡ gì.');
        }
        $candidates = Candidate::where('role_profile_id', $profile->id)->get();
        CandidateReview::whereIn('candidate_id', $candidates->modelKeys())->delete();
        $candidates->each->delete();
        RoleProfileRequirement::whereIn('id', $samples)->orderByRaw('alternative_of_id IS NULL')->get()->each->delete();
        $this->info("✓ Đã gỡ {$samples->count()} điều kiện và {$candidates->count()} ứng viên giả lập.");

        return self::SUCCESS;
    }

    private function profile(): ?RoleProfile
    {
        return RoleProfile::whereHas('jobPosition', fn ($q) => $q->where('code', self::POSITION)->whereHas('organization', fn ($o) => $o->where('slug', 'demo')))->oldest()->first();
    }

    private function major(string $level, string $code): string
    {
        return AcademicMajor::where(['education_level' => $level, 'code' => $code])->value('id') ?? throw new DomainException("Không có ngành {$code} trong danh mục.");
    }

    private function certificate(string $code): string
    {
        return ForeignLanguageCertificate::where('code', $code)->value('id') ?? throw new DomainException("Không có chứng chỉ {$code} trong danh mục.");
    }

    private function job(string $code): string
    {
        return JobCategory::where('code', $code)->whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->value('id') ?? throw new DomainException("Không có nghề {$code} trong danh mục.");
    }
}
