<?php

namespace App\Services;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Support\AreaScope;
use App\Support\BatchMemo;
use App\Support\PeriodLock;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Modules\ActivityLog\Core\ActivityLogger;

/**
 * Chép hồ sơ từ kỳ gần nhất sang kỳ đang nhập, để chỉ phải hỏi lại phần thay đổi. Dòng chép luôn chờ xác nhận. Bấm nhiều lần không sinh
 * trùng: người đã có hồ sơ trong kỳ (kể cả ở dòng đã gộp) thì bỏ qua, và mỗi đơn vị chỉ chạy một lượt mỗi lúc.
 */
class LaborProfileCarrier
{
    /** Số hồ sơ mỗi lần bấm. */
    public const LIMIT = 500;

    /** Thâm niên không chép: nó tính tại ngày cuối kỳ nên năm sau đã khác. */
    private const COPIED = [
        'birth_year', 'employment_status', 'formality', 'job_category_id', 'ward_code', 'is_grassroots_official', 'qualification_level', 'academic_major_id',
        'digital_skill_level', 'social_insurance', 'wants_training', 'training_major_id', 'is_skilled_uncertified',
    ];

    /** Kỳ gần nhất trước kỳ này có hồ sơ mà người dùng được xem; null = không có gì để chép. */
    public function sourceOf(ReportingPeriod $period, User $actor, ?string $organizationId): ?ReportingPeriod
    {
        return ReportingPeriod::where('starts_on', '<', $period->starts_on)->whereIn('id', $this->visible($actor, $organizationId)->select('period_id'))
            ->orderByDesc('starts_on')->orderByDesc('ends_on')->first();
    }

    /** Số người có thể chép ngay bây giờ. */
    public function countFor(ReportingPeriod $period, ReportingPeriod $source, User $actor, ?string $organizationId): int
    {
        return $this->candidates($period, $source, $actor, $organizationId)->count();
    }

    /** @return array{carried: int, failed: int, left: int, from: string} */
    public function carry(ReportingPeriod $period, User $actor, ?string $organizationId): array
    {
        // Cán bộ xã cùng một đơn vị mà khác xã thì không phải chờ nhau.
        $wards = AreaScope::for($actor)->wardCodes;
        $unit  = ($organizationId ?? 'moi-don-vi') . ($wards === null ? '' : ':' . collect($wards)->sort()->join(','));

        return PeriodLock::forUnit($period->id, $unit, fn () => BatchMemo::during(function () use ($period, $actor, $organizationId) {
            $source = $this->sourceOf($period, $actor, $organizationId) ?? throw new DomainException('Chưa có kỳ trước nào để chép.');
            $total  = $this->candidates($period, $source, $actor, $organizationId)->count();
            $rows   = $this->candidates($period, $source, $actor, $organizationId)->with('person')->orderBy('labor_profiles.id')->limit(self::LIMIT)->get();
            $this->prime($rows->pluck('person')->keyBy('id'));
            $failed = $taken = 0;
            foreach ($rows as $old) {
                try {
                    $this->copy($old, $period, $actor, $organizationId);
                } catch (UniqueConstraintViolationException) {
                    $taken++; // đơn vị khác cùng được đồng ý vừa nhập hồ sơ của người này
                } catch (DomainException) {
                    $failed++; // xã đã nộp, mã xã hoặc ngành không còn dùng: phải nhập tay
                }
            }

            return ['carried' => $rows->count() - $failed - $taken, 'failed' => $failed, 'left' => $total - $rows->count(), 'from' => $source->name];
        }));
    }

    /** Đọc một lần cho cả lượt những gì LaborProfile sẽ kiểm ở từng dòng. @param Collection<string, Person> $people */
    private function prime(Collection $people): void
    {
        $ids       = $people->keys();
        $roots     = $people->map(fn (Person $person) => $person->merged_into_person_id ?? $person->id);
        $merged    = Person::whereIn('merged_into_person_id', $roots->unique()->values())->orderBy('id')->get(['id', 'merged_into_person_id'])->groupBy('merged_into_person_id');
        $synthetic = PersonIdentifier::whereIn('person_id', $ids)->where('is_synthetic', true)->pluck('person_id')->flip();
        $signed    = Consent::covering(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics, null)->whereIn('person_id', $ids)->pluck('person_id')->flip();
        $known     = [];
        foreach ($people as $id => $person) {
            $known["nguoi:{$id}"]    = $person;
            $known["cac-dong:{$id}"] = [$roots[$id], ...($merged[$roots[$id]] ?? collect())->pluck('id')->all()];
            $known["gia-lap:{$id}"]  = $synthetic->has($id);
            $known["dong-y:{$id}:" . DataCategory::LaborProfile->value] = $signed->has($id);
        }
        BatchMemo::prime($known);
    }

    private function copy(LaborProfile $old, ReportingPeriod $period, User $actor, ?string $organizationId): void
    {
        $data = array_intersect_key($old->getAttributes(), array_flip(self::COPIED));
        foreach (LaborProfile::SENSITIVE as $field => $category) {
            if ($old->{$field} !== null && $old->person->allows($category, ConsentPurpose::LaborStatistics, $organizationId)) {
                $data[$field] = $old->{$field};
            }
        }
        $new = LaborProfile::create([...$data, 'person_id' => $old->person_id, 'period_id' => $period->id, 'entered_by' => $actor->id, 'carried_from_id' => $old->id]);
        ActivityLogger::record('privacy', 'labor_profile.created', $new, ['actor_id' => $actor->id, 'carried_from' => $old->id]);
    }

    /** @return Builder<LaborProfile> hồ sơ kỳ trước của người chưa có hồ sơ trong kỳ này */
    private function candidates(ReportingPeriod $period, ReportingPeriod $source, User $actor, ?string $organizationId): Builder
    {
        // Người đã có hồ sơ trong kỳ này, kể cả ở dòng khác của cùng người (dòng chính, dòng đã gộp, hoặc hai dòng cùng gộp vào một). Tách từng trường hợp
        // để CSDL dùng được chỉ mục: gộp thành một phép so COALESCE thì phải so mọi hồ sơ của kỳ với mọi người.
        $taken = fn ($q) => $q->selectRaw('1')->from('labor_profiles as mine')->where('mine.period_id', $period->id);

        return $this->visible($actor, $organizationId)->where('labor_profiles.period_id', $source->id)->select('labor_profiles.*')
            ->leftJoin('labor_profiles as already', fn ($j) => $j->on('already.person_id', '=', 'labor_profiles.person_id')->where('already.period_id', $period->id))->whereNull('already.id')
            ->whereNotExists(fn ($q) => $taken($q)->join('persons as same', 'same.id', '=', 'mine.person_id')->whereNotNull('same.merged_into_person_id')->whereColumn('same.merged_into_person_id', 'labor_profiles.person_id'))
            ->whereNotExists(fn ($q) => $taken($q)->join('persons as me', 'me.merged_into_person_id', '=', 'mine.person_id')->whereNotNull('me.merged_into_person_id')->whereColumn('me.id', 'labor_profiles.person_id'))
            ->whereNotExists(fn ($q) => $taken($q)->join('persons as same', 'same.id', '=', 'mine.person_id')->join('persons as me', 'me.merged_into_person_id', '=', 'same.merged_into_person_id')
                ->whereNotNull('me.merged_into_person_id')->whereColumn('me.id', 'labor_profiles.person_id'));
    }

    /** @return Builder<LaborProfile> */
    private function visible(User $actor, ?string $organizationId): Builder
    {
        return AreaScope::for($actor)->limitLaborProfiles(LaborProfile::counted($organizationId));
    }
}
