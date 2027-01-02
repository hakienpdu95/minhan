<?php

namespace App\Services;

use App\Enums\AreaType;
use App\Enums\CorrectionStatus;
use App\Enums\DigitalSkillLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\QualificationLevel;
use App\Enums\SocialInsurance;
use App\Models\PeriodCorrectionItem;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use Illuminate\Support\Collection;

/**
 * Số đã công bố của kỳ đã chốt: bản đóng băng, cộng các bản đính chính đã duyệt. Mọi trang và file của kỳ đã chốt đều đọc qua đây; không nơi
 * nào tính lại từ hồ sơ lao động. Bản đóng băng không bị sửa, nên số gốc luôn xem được.
 */
class PublishedFigures
{
    /** Các ô đếm người lao động, phải qua luật ẩn nhóm nhỏ. Còn lại là số do tổ chức khai. */
    private const PEOPLE = [
        'summary' => ['total', 'entered'], 'status' => true, 'formality' => true, 'qualification' => true, 'digital' => true, 'insurance' => true, 'wants' => true,
        'gender' => true, 'area' => true, 'skilled' => true, 'lf_qualification' => true, 'lf_digital' => true,
    ];

    private const PEOPLE_METRICS = ['employed', 'unemployed', 'wants'];

    /** @return Collection<int, object> dimension, item_key, item_name, metric, value (null = ẩn), original */
    public function of(ReportingPeriod $period, string $scopeKey): Collection
    {
        return $this->many(collect([$period->id]), $scopeKey)->get($period->id, collect());
    }

    /**
     * @param  Collection<int, string>  $periodIds
     * @return Collection<string, Collection<int, object>> id kỳ => các ô
     */
    public function many(Collection $periodIds, string $scopeKey, ?string $dimension = null): Collection
    {
        $items = PeriodCorrectionItem::query()->join('period_corrections as c', 'c.id', '=', 'period_correction_items.correction_id')
            ->whereIn('c.period_id', $periodIds)->where('c.status', CorrectionStatus::Approved)->where('scope_key', $scopeKey)
            ->orderBy('c.approved_at')->orderBy('c.number')->get(['period_correction_items.*', 'c.period_id as for_period'])
            ->groupBy('for_period')->map(fn ($rows) => $rows->keyBy(fn ($item) => $item->cell())); // bản duyệt sau cùng thắng

        return ReportingPeriodSnapshot::with(['values' => fn ($q) => $q->when($dimension, fn ($v) => $v->where('dimension', $dimension))])->where('scope_key', $scopeKey)->whereIn('period_id', $periodIds)->get()
            ->mapWithKeys(fn ($snapshot) => [$snapshot->period_id => $this->apply($snapshot, $items->get($snapshot->period_id, collect()))]);
    }

    /** Tên của một con số, cho màn hình đính chính và báo cáo. */
    public static function label(string $dimension, string $key, string $metric, ?string $name): string
    {
        $enum = fn (string $class) => $class::tryFrom($key)?->label();
        $item = $key === SupplyDemandReport::UNKNOWN ? 'chưa có thông tin' : ($name ?? match ($dimension) {
            'summary'       => ['total' => 'Hồ sơ lao động đã xác nhận', 'entered' => 'Hồ sơ lao động đã nhập', 'demand' => 'Cần tuyển', 'confirmed' => 'Cần tuyển, đã xác nhận', 'offerings' => 'Ngành đào tạo đã khai',
                'offerings_confirmed' => 'Ngành đào tạo đã xác nhận', 'demand_with_skills' => 'Cần tuyển, có khai năng lực'][$key] ?? null,
            'orders'        => ['ordered' => 'đã đặt', 'taken' => 'cơ sở đã nhận', 'trained' => 'đã đào tạo'][$key] ?? null,
            'status'        => $enum(EmploymentStatus::class),
            'formality'     => $enum(EmploymentFormality::class),
            'qualification', 'lf_qualification' => $enum(QualificationLevel::class),
            'digital', 'lf_digital' => $enum(DigitalSkillLevel::class),
            'insurance'     => $enum(SocialInsurance::class),
            'gender'        => $enum(Gender::class),
            'area'          => $enum(AreaType::class),
            default         => ['yes' => 'có', 'no' => 'không'][$key] ?? null,
        } ?? $key);
        $group = ['status' => 'Tình trạng việc làm', 'formality' => 'Tính chất công việc', 'qualification' => 'Trình độ', 'digital' => 'Kỹ năng số', 'insurance' => 'Bảo hiểm xã hội',
            'wants' => 'Nhu cầu học nghề', 'gender' => 'Giới tính', 'area' => 'Địa bàn', 'skilled' => 'Có tay nghề, không văn bằng', 'lf_qualification' => 'Trình độ của lực lượng lao động', 'lf_digital' => 'Kỹ năng số của lực lượng lao động', 'orders' => 'Đơn đặt hàng đào tạo', 'jobs' => 'Nhóm nghề', 'wards' => 'Xã, phường',
            'matches' => 'Nghề', 'skills' => 'Năng lực yêu cầu', 'training_jobs' => 'Đào tạo theo nhóm nghề', 'training_fields' => 'Học nghề theo lĩnh vực'][$dimension] ?? null;
        $what = ['employed' => 'đang làm việc', 'unemployed' => 'đang tìm việc', 'demand' => 'cần tuyển', 'needed' => 'cần tuyển', 'advanced' => 'yêu cầu từ cấp Thành thạo', 'confirmed' => 'cần tuyển, đã xác nhận',
            'quota' => 'chỉ tiêu tuyển sinh', 'graduates' => 'tốt nghiệp', 'wants' => 'muốn học'][$metric] ?? null;

        return ($group ? "{$group}: " : '') . $item . ($what ? " – {$what}" : '');
    }

    public static function countsPeople(string $dimension, string $key, string $metric): bool
    {
        $rule = self::PEOPLE[$dimension] ?? false;

        return $rule === true || (is_array($rule) && in_array($key, $rule, true)) || in_array($metric, self::PEOPLE_METRICS, true);
    }

    /** @param  Collection<string, PeriodCorrectionItem>  $items */
    private function apply(ReportingPeriodSnapshot $snapshot, Collection $items): Collection
    {
        $cells = $snapshot->values->toBase()->map(fn ($v) => (object) [
            'dimension' => $v->dimension, 'item_key' => $v->item_key, 'item_name' => $v->item_name, 'metric' => $v->metric, 'original' => $v->value,
            'value' => $v->value !== null && ($item = $items->get("{$v->dimension}|{$v->item_key}|{$v->metric}")) ? (int) $item->corrected_value : $v->value,
        ]);
        if ($items->isNotEmpty()) {
            foreach ($cells->filter(fn ($c) => self::countsPeople($c->dimension, $c->item_key, $c->metric))->groupBy(fn ($c) => $c->dimension . '|' . $c->metric) as $group) {
                $group->contains(fn ($c) => $c->value !== $c->original) && $this->protect($group, $group[0]->dimension === 'summary', $snapshot->min_cell_size);
            }
        }

        return $cells;
    }

    /** Số sau đính chính vẫn phải ẩn nhóm ít người; chỉ còn một ô ẩn thì ẩn thêm ô nhỏ kế tiếp để không trừ ngược ra được. */
    private function protect(Collection $group, bool $standalone, int $min): void
    {
        $hides = false;
        foreach ($group as $cell) {
            if ($cell->value !== null && $cell->value > 0 && $cell->value < $min) {
                $cell->value = null;
                $hides       = true;
            }
        }
        if ($hides && ! $standalone && $group->whereNull('value')->count() === 1) {
            $next = $group->filter(fn ($c) => $c->value > 0)->sortBy('value')->first();
            $next && $next->value = null;
        }
    }
}
