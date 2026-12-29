<?php

namespace App\Console\Commands;

use App\Enums\EducationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\RoleEnum;
use App\Models\AcademicMajor;
use App\Models\DataSource;
use App\Models\EquipmentBooking;
use App\Models\EquipmentShare;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\EquipmentShareWriter;
use App\Services\TrainingOrderWriter;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\RoleProfile\Models\JobCategory;

/**
 * Hai cơ sở đào tạo mẫu, vài đơn đặt hàng và đơn mượn thiết bị giả lập, dựa trên sample:pilot-positions. Chỉ dev/test.
 *
 * Nhận biết: tổ chức có slug bắt đầu bằng mau-dao-tao-, số liệu mang nguồn MOCK trong kỳ MOCK-2027.
 */
class SeedTrainingExchange extends Command
{
    private const SLUG = 'mau-dao-tao-';

    private const NOTE = 'Dữ liệu mẫu';

    private const CENTERS = ['1' => 'Trường Cao đẳng nghề (dữ liệu mẫu)', '2' => 'Trung tâm GDNN (dữ liệu mẫu)'];

    /** Cơ sở, mã ngành, trình độ, nghề ra làm, chỉ tiêu. */
    private const OFFERINGS = [
        ['1', '520225', EducationLevel::College, '7421', 60], ['1', '510304', EducationLevel::College, '3115', 40],
        ['1', '510312', EducationLevel::College, '3114', 50], ['2', '520225', EducationLevel::Intermediate, '7421', 35], ['2', '340452', EducationLevel::Intermediate, '4321', 45],
    ];

    /** Cơ sở, thiết bị, số lượng, số dùng được, số cho mượn. */
    private const EQUIPMENT = [['1', 'Robot công nghiệp 6 trục (mẫu)', 4, 3, 2], ['1', 'Trạm hàn linh kiện SMD (mẫu)', 30, 28, 10], ['2', 'Xe nâng điện (mẫu)', 5, 5, 2]];

    protected $signature = 'sample:training-exchange {--remove : Gỡ toàn bộ dữ liệu mẫu này}';

    protected $description = 'Nạp hoặc gỡ cơ sở đào tạo, đơn đặt hàng và đơn mượn thiết bị giả lập';

    public function handle(TrainingOrderWriter $orders, EquipmentShareWriter $shares): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }

        try {
            DB::transaction(fn () => $this->option('remove') ? $this->remove() : $this->seed($orders, $shares));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'foreign key constraint')) {
                throw $e;
            }
            $this->error('Tổ chức hoặc tài khoản mẫu đang được dùng ở nơi khác, chưa gỡ gì.');

            return self::FAILURE;
        } finally {
            setPermissionsTeamId(null);
        }

        return self::SUCCESS;
    }

    private function seed(TrainingOrderWriter $orders, EquipmentShareWriter $shares): void
    {
        if ($this->centers()->exists()) {
            $this->info('✓ Đã có dữ liệu mẫu. Dùng --remove rồi chạy lại nếu muốn nạp mới.');

            return;
        }
        $period   = ReportingPeriod::where('code', 'MOCK-2027')->first() ?? throw new DomainException('Chưa có kỳ giả lập. Chạy LaborMockSeeder trước.');
        $source   = DataSource::where('code', 'MOCK')->firstOrFail()->id;
        $reviewer = $this->user('regulator');
        $sender   = $this->user('org_manager');
        $demands  = $this->pilotDemands($period);

        [$centers, $staff] = [[], []];
        foreach (self::CENTERS as $key => $name) {
            $centers[$key] = Organization::create(['name' => $name, 'slug' => self::SLUG . $key, 'status' => 'active', 'org_type' => 'enterprise']);
            setPermissionsTeamId($centers[$key]->id);
            $staff[$key] = User::create(['name' => "Cơ sở đào tạo mẫu {$key}", 'email' => "training_center{$key}@demo.test", 'password' => Hash::make('password'), 'organization_id' => $centers[$key]->id, 'email_verified_at' => now()]);
            $staff[$key]->assignRole(RoleEnum::TrainingCenter->value);
        }

        $keys      = fn (string $center) => ['organization_id' => $centers[$center]->id, 'period_id' => $period->id, 'data_source_id' => $source];
        $offerings = [];
        foreach (self::OFFERINGS as [$center, $major, $level, $job, $quota]) {
            $offering = TrainingOffering::create([...$keys($center), 'academic_major_id' => AcademicMajor::where('code', $major)->where('education_level', $level)->firstOrFail()->id,
                'job_category_id' => JobCategory::where('code', $job)->firstOrFail()->id, 'enrollment_quota' => $quota]);
            $offering->confirm($reviewer);
            $offerings["{$center}-{$job}"] = $offering->id;
        }
        $shared = [];
        foreach (self::EQUIPMENT as [$center, $name, $quantity, $usable, $lend]) {
            $equipment = TrainingEquipment::create([...$keys($center), 'name' => $name, 'quantity' => $quantity, 'usable_quantity' => $usable]);
            $equipment->confirm($reviewer);
            $shared[] = $shares->share($equipment, $lend, 'Bên mượn tự vận chuyển và bồi thường nếu hỏng', true, $staff[$center]);
        }

        // Đơn chỉ đặt được trên nhu cầu đã xác nhận.
        foreach ($demands as $demand) {
            if ($demand->status === RecruitmentDemandStatus::Planned) {
                $demand->confirm($reviewer);
            }
        }
        $order = fn (string $job, string $center, int $quantity) => $orders->place($demands[$job], $offerings["{$center}-{$job}"], $quantity, today()->addMonths(9)->format('Y-m-d'), self::NOTE, $sender);
        $orders->accept($order('7421', '1', 15), 'Khai giảng sau 1 tháng', $staff['1']);
        $order('3115', '1', 10);
        $orders->reject($order('4321', '2', 14), 'Đã đủ chỉ tiêu trong kỳ', $staff['2']);

        $book = fn (EquipmentShare $share, string $borrower, int $quantity, int $from) => $shares->book($share, $centers[$borrower]->id, $quantity,
            today()->addDays($from)->format('Y-m-d'), today()->addDays($from + 20)->format('Y-m-d'), self::NOTE . ': thực hành cuối khóa', $staff[$borrower]);
        $shares->accept($book($shared[0], '2', 1, 10), null, $staff['1']);
        $book($shared[2], '1', 1, 15);

        $this->info('✓ 2 cơ sở đào tạo mẫu, 3 đơn đặt hàng, 3 thiết bị chia sẻ, 2 đơn mượn. Tài khoản: training_center1@demo.test, training_center2@demo.test.');
    }

    private function remove(): void
    {
        $centers = $this->centers()->get();
        if ($centers->isEmpty()) {
            $this->info('✓ Không có dữ liệu mẫu để gỡ.');

            return;
        }
        $ids      = $centers->modelKeys();
        $orders   = TrainingOrder::whereIn('organization_id', $ids)->orWhereIn('provider_id', $ids)->get();
        $bookings = EquipmentBooking::whereIn('organization_id', $ids)->orWhereIn('provider_id', $ids)->get();
        $users    = User::whereIn('organization_id', $ids)->get();
        $typed    = $orders->contains(fn ($o) => $o->note !== self::NOTE) || $bookings->contains(fn ($b) => ! str_starts_with($b->purpose, self::NOTE));
        $added    = $users->contains(fn ($u) => ! preg_match('/^training_center[12]@demo\.test$/', $u->email));
        foreach ([TrainingOffering::class, TrainingEquipment::class] as $model) {
            $added = $added || $model::withoutTenant()->whereIn('organization_id', $ids)->whereHas('dataSource', fn ($q) => $q->where('code', '!=', 'MOCK'))->exists();
        }
        if ($typed || $added) {
            throw new DomainException('Có đơn, tài khoản hoặc số liệu do người dùng thêm vào cơ sở mẫu, chưa gỡ gì.');
        }

        $demands = RecruitmentDemand::withoutTenant()->whereIn('id', $orders->pluck('recruitment_demand_id'))->get();
        $bookings->each->delete();
        EquipmentShare::whereIn('organization_id', $ids)->delete();
        $orders->each->delete();
        // Nhu cầu mẫu trở lại dự kiến như trước khi chạy lệnh này.
        foreach ($demands as $demand) {
            if ($demand->status === RecruitmentDemandStatus::Confirmed && ! TrainingOrder::where('recruitment_demand_id', $demand->id)->exists()) {
                $demand->reopen();
            }
        }
        foreach ([TrainingOffering::class, TrainingEquipment::class] as $model) {
            $model::withoutTenant()->whereIn('organization_id', $ids)->get()->each(function ($row) {
                $row->reopen();
                $row->delete();
            });
        }
        DB::table('model_has_roles')->whereIn('model_id', $users->modelKeys())->delete();
        DB::table('sessions')->whereIn('user_id', $users->modelKeys())->delete();
        DB::table('persons')->whereIn('user_id', $users->modelKeys())->exists() && throw new DomainException('Tài khoản mẫu đã gắn với một hồ sơ cá nhân, chưa gỡ gì.');
        DB::table('users')->whereIn('id', $users->modelKeys())->delete();
        DB::table('organizations')->whereIn('id', $ids)->delete();
        $this->info('✓ Đã gỡ cơ sở đào tạo, đơn đặt hàng và đơn mượn giả lập.');
    }

    /** Nhu cầu mẫu đông người nhất của từng nghề cần đặt hàng. */
    private function pilotDemands(ReportingPeriod $period): Collection
    {
        $found = RecruitmentDemand::withoutTenant()->where('period_id', $period->id)->whereHas('competencies')->whereHas('dataSource', fn ($q) => $q->where('code', 'MOCK'))
            ->whereHas('jobCategory', fn ($q) => $q->whereIn('code', ['7421', '3115', '4321']))->with('jobCategory')->orderBy('quantity')->get()->keyBy('jobCategory.code');

        return $found->count() === 3 ? $found : throw new DomainException('Chưa có nhu cầu mẫu. Chạy sample:pilot-positions trước.');
    }

    private function centers(): Builder
    {
        return Organization::where('slug', 'like', self::SLUG . '%');
    }

    private function user(string $name): User
    {
        return User::where('email', "{$name}@demo.test")->first() ?? throw new DomainException('Chưa có tài khoản demo.');
    }
}
