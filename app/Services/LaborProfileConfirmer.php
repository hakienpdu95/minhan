<?php

namespace App\Services;

use App\Enums\LaborProfileStatus;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Support\PeriodLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/** Xác nhận hồ sơ lao động: chỉ hồ sơ đã xác nhận mới vào số tổng hợp, và người xác nhận phải khác người nhập. */
class LaborProfileConfirmer
{
    /** Số hồ sơ xét mỗi lần bấm xác nhận hàng loạt. */
    public const LIMIT = 500;

    public function __construct(private readonly LaborProfileCheck $check) {}

    public function confirm(LaborProfile $profile, User $actor): void
    {
        DB::transaction(function () use ($profile, $actor) {
            PeriodLock::forWriting($profile->period_id);
            $this->apply(LaborProfile::whereKey($profile->id)->lockForUpdate()->firstOrFail(), $actor, 'individual');
        });
    }

    /**
     * Xác nhận các hồ sơ của một đơn vị. Hồ sơ thiếu trường bắt buộc, có điều bất thường, hoặc do chính người này nhập thì bỏ qua.
     *
     * @param  Builder<LaborProfile>  $query  hồ sơ của đơn vị, đã giới hạn theo quyền xem của người bấm
     * @param  string  $unit  đơn vị đang xác nhận, xem PeriodLock::forUnit()
     * @return array{confirmed: int, incomplete: int, unusual: int, own: int, left: int}
     */
    public function confirmMany(ReportingPeriod $period, Builder $query, User $actor, string $unit = 'moi-don-vi'): array
    {
        return PeriodLock::forUnit($period->id, $unit, function () use ($period, $query, $actor) {
            $pending = fn () => (clone $query)->where('period_id', $period->id)->where('labor_profiles.status', LaborProfileStatus::Pending);
            $own     = $pending()->where('entered_by', $actor->id)->count();
            $others  = fn () => $pending()->where(fn ($q) => $q->whereNull('entered_by')->orWhere('entered_by', '!=', $actor->id));
            $result  = ['confirmed' => 0, 'incomplete' => 0, 'unusual' => 0, 'own' => $own, 'left' => 0];

            // Duyệt hết theo từng phần để hồ sơ thiếu thông tin ở đầu danh sách không che mất hồ sơ đủ ở sau.
            $last = null;
            while (($ids = $others()->when($last, fn ($q) => $q->where('labor_profiles.id', '>', $last))->orderBy('labor_profiles.id')->limit(200)->pluck('labor_profiles.id'))->isNotEmpty()) {
                $last = $ids->last();
                // Tìm không khóa rồi khóa theo khóa chính: khóa ngay trong câu tìm thì CSDL khóa luôn hồ sơ của đơn vị khác mà nó duyệt qua.
                foreach (LaborProfile::whereKey($ids)->forceIndex('PRIMARY')->orderBy('id')->lockForUpdate()->get() as $profile) {
                    if ($profile->status !== LaborProfileStatus::Pending || $profile->entered_by === $actor->id) {
                        continue; // vừa đổi trong lúc chờ khóa
                    }
                    if ($this->check->missing($profile) !== []) {
                        $result['incomplete']++;
                    } elseif ($this->check->warnings($profile, $period) !== []) {
                        $result['unusual']++;
                    } elseif ($result['confirmed'] >= self::LIMIT) {
                        $result['left']++;
                    } else {
                        $this->apply($profile, $actor, 'bulk');
                        $result['confirmed']++;
                    }
                }
            }

            return $result;
        });
    }

    private function apply(LaborProfile $profile, User $actor, string $mode): void
    {
        $profile->confirm($actor);
        ActivityLogger::record('privacy', 'labor_profile.confirmed', $profile, ['actor_id' => $actor->id, 'confirmation_mode' => $mode]);
    }
}
