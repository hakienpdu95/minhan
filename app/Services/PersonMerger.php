<?php

namespace App\Services;

use App\Enums\ExchangeStatus;
use App\Enums\ReportingPeriodStatus;
use App\Models\LaborProfile;
use App\Models\Membership;
use App\Models\Person;
use App\Models\PersonMerge;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrderParticipant;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;

/**
 * Gộp hai dòng persons của cùng một người, và hoàn tác. Dòng phụ chỉ trỏ về dòng chính: hồ sơ lao động, minh chứng, Bản sao số và phiếu
 * đồng ý nằm nguyên ở dòng cũ, nên không đụng dữ liệu đã khóa và không mở rộng đồng ý. Luật: docs/noi-ban-sao-so-ho-so-lao-dong.md.
 * Chưa có màn hình gộp tay; gọi từ mã nguồn.
 */
class PersonMerger
{
    /** @param  Person  $target  dòng chính, là dòng giữ số định danh */
    public function merge(Person $source, Person $target, User $actor, string $reason, string $verificationRef): PersonMerge
    {
        if (trim($reason) === '' || trim($verificationRef) === '') {
            throw new DomainException('Phải có lý do và căn cứ đối chiếu.');
        }

        return DB::transaction(function () use ($source, $target, $actor, $reason, $verificationRef) {
            [$source, $target, $children] = $this->lock($source->id, $target->id);
            if ($source->is($target)) {
                throw new DomainException('Không gộp một người với chính họ.');
            }
            if ($source->merged_into_person_id !== null || $target->merged_into_person_id !== null) {
                throw new DomainException('Một trong hai dòng đã được gộp trước đó. Hãy gộp trên dòng chính của nó.');
            }
            if ($source->user_id !== null && $target->user_id !== null) {
                throw new DomainException('Cả hai dòng đều có tài khoản. Hãy xử lý tài khoản thừa trước.');
            }
            $this->assertSameIdentity($source, $target);
            $this->assertNothingPending($source);
            $duplicates  = $this->duplicatePeriods($source, $target);
            $memberships = $this->movableMemberships($source, $target);

            // Thứ tự bắt buộc: con trỏ thẳng về dòng chính, nhả tài khoản, trỏ dòng phụ, rồi dòng chính mới nhận tài khoản.
            foreach ($children as $child) {
                $child->forceFill(['merged_into_person_id' => $target->id])->save();
            }
            $userId = $source->user_id;
            $flags  = ['source' => $source->is_independent, 'target' => $target->is_independent];
            $source->forceFill(['user_id' => null, 'merged_into_person_id' => $target->id, 'is_independent' => true])->save();
            Membership::whereIn('id', $memberships)->update(['person_id' => $target->id]);
            $target->forceFill([...($userId ? ['user_id' => $userId] : []), 'is_independent' => $target->activeMembership() === null])->save();

            $merge = PersonMerge::create([
                'source_person_id' => $source->id, 'target_person_id' => $target->id, 'merged_by' => $actor->id, 'merged_at' => now(),
                'reason' => trim($reason), 'verification_ref' => trim($verificationRef), 'duplicate_periods' => $duplicates ?: null,
                'moved_refs' => ['user_id' => $userId, 'memberships' => $memberships, 'children' => $children->modelKeys(), 'is_independent' => $flags],
            ]);
            ActivityLogger::record('privacy', 'person.merged', $target, ['actor_id' => $actor->id, 'merge_id' => $merge->id, 'source_person_id' => $source->id, 'duplicate_periods' => count($duplicates)], LogLevel::Warning);

            return $merge;
        });
    }

    public function unmerge(PersonMerge $merge, User $actor, string $reason): void
    {
        if (trim($reason) === '') {
            throw new DomainException('Nêu lý do hoàn tác.');
        }
        DB::transaction(function () use ($merge, $actor, $reason) {
            [$source, $target] = $this->lock($merge->source_person_id, $merge->target_person_id);
            $merge = PersonMerge::whereKey($merge->id)->lockForUpdate()->firstOrFail();
            if ($merge->unmerged_at !== null) {
                throw new DomainException('Lần gộp này đã được hoàn tác.');
            }
            if ($target->merged_into_person_id !== null || $source->merged_into_person_id !== $target->id) {
                throw new DomainException('Dòng chính đã bị gộp tiếp vào người khác. Hoàn tác lần gộp sau trước.');
            }
            $moved = $merge->moved_refs;
            if ($moved['user_id'] !== null && $target->user_id !== $moved['user_id']) {
                throw new DomainException('Tài khoản của dòng chính đã thay đổi sau khi gộp, không tự hoàn tác được.');
            }
            $memberships = Membership::whereIn('id', $moved['memberships'])->lockForUpdate()->get();
            if ($memberships->count() !== count($moved['memberships']) || $memberships->contains(fn ($m) => $m->person_id !== $target->id)) {
                throw new DomainException('Tư cách thành viên đã thay đổi sau khi gộp, không tự hoàn tác được.');
            }
            if ($moved['user_id'] !== null && Membership::where('person_id', $target->id)->whereNotIn('id', $moved['memberships'])->where('created_at', '>', $merge->merged_at)->exists()) {
                throw new DomainException('Tài khoản đã tham gia thêm tổ chức sau khi gộp, không rõ thuộc dòng nào nên không tự hoàn tác được.');
            }
            $children = Person::whereIn('id', $moved['children'])->lockForUpdate()->get();
            if ($children->count() !== count($moved['children']) || $children->contains(fn ($child) => $child->merged_into_person_id !== $target->id)) {
                throw new DomainException('Có dòng đi kèm đã được gộp hoặc tách riêng sau đó. Xử lý dòng đó trước.');
            }

            $moved['user_id'] !== null && $target->forceFill(['user_id' => null])->save();
            Membership::whereIn('id', $moved['memberships'])->update(['person_id' => $source->id]);
            $source->forceFill(['merged_into_person_id' => null, 'user_id' => $moved['user_id'], 'is_independent' => $moved['is_independent']['source']])->save();
            foreach ($children as $child) {
                $child->forceFill(['merged_into_person_id' => $source->id])->save();
            }
            $target->forceFill(['is_independent' => $target->activeMembership() === null])->save();
            $merge->update(['unmerged_by' => $actor->id, 'unmerged_at' => now(), 'unmerge_reason' => trim($reason)]);
            ActivityLogger::record('privacy', 'person.unmerged', $target, ['actor_id' => $actor->id, 'merge_id' => $merge->id, 'source_person_id' => $source->id], LogLevel::Warning);
        });
    }

    /**
     * Khóa mọi dòng liên quan theo id tăng dần, để hai lần gộp chạy cùng lúc không khóa chéo nhau.
     *
     * @return array{0: Person, 1: Person, 2: Collection<int, Person>} dòng phụ, dòng chính, các dòng đang trỏ về dòng phụ
     */
    private function lock(string $sourceId, string $targetId): array
    {
        $rows = Person::where(fn ($q) => $q->whereIn('id', [$sourceId, $targetId])->orWhereIn('merged_into_person_id', [$sourceId, $targetId]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return [$rows[$sourceId] ?? throw new DomainException('Không tìm thấy người cần gộp.'), $rows[$targetId] ?? throw new DomainException('Không tìm thấy người cần gộp.'),
            $rows->where('merged_into_person_id', $sourceId)];
    }

    private function assertSameIdentity(Person $source, Person $target): void
    {
        if ($source->identifiers()->exists()) {
            throw new DomainException($target->identifiers()->exists() ? 'Hai dòng có hai số định danh khác nhau, đây là hai người.' : 'Dòng giữ số định danh phải là dòng chính.');
        }
    }

    private function assertNothingPending(Person $source): void
    {
        if (AppraisalAssignment::where(fn ($q) => $q->where('subject_person_id', $source->id)->orWhere('assessor_person_id', $source->id))
            ->whereHas('form', fn ($q) => $q->whereIn('status', [AppraisalFormStatus::Draft, AppraisalFormStatus::Submitted]))->exists()) {
            throw new DomainException('Dòng phụ còn phiếu đánh giá chưa xong. Hoàn thành hoặc hủy phiếu trước khi gộp.');
        }
        if (TrainingOrderParticipant::where('person_id', $source->id)->seated()->whereHas('order', fn ($q) => $q->whereIn('status', ExchangeStatus::RUNNING))->exists()) {
            throw new DomainException('Dòng phụ đang học theo một đơn đào tạo. Chờ đơn hoàn thành hoặc ghi thôi học trước khi gộp.');
        }
        if (Evidence::where('person_id', $source->id)->where(fn ($q) => $q->whereDoesntHave('verification')
            ->orWhereHas('verification', fn ($v) => $v->where('verification_status', EvidenceVerificationStatus::Pending)))->exists()) {
            throw new DomainException('Dòng phụ còn minh chứng chờ xác minh. Xử lý xong rồi gộp.');
        }
    }

    /** @return list<string> kỳ đã chốt có hồ sơ ở cả hai dòng */
    private function duplicatePeriods(Person $source, Person $target): array
    {
        $periodsOf = fn (Person $person) => LaborProfile::whereIn('person_id', $person->groupIds())->select('period_id');
        $both      = ReportingPeriod::whereIn('id', $periodsOf($source))->whereIn('id', $periodsOf($target))->orderBy('starts_on')->get();
        if ($open = $both->first(fn (ReportingPeriod $period) => $period->status !== ReportingPeriodStatus::Locked)) {
            throw new DomainException("Cả hai dòng đều có hồ sơ trong kỳ {$open->code} chưa chốt. " . ($open->status === ReportingPeriodStatus::Pending ? 'Trả kỳ về rồi xóa' : 'Xóa') . ' một hồ sơ trước khi gộp.');
        }

        return $both->modelKeys();
    }

    /** @return list<string> tư cách thành viên đi theo tài khoản */
    private function movableMemberships(Person $source, Person $target): array
    {
        $mine = Membership::where('person_id', $source->id)->activeNow()->get();
        if (Membership::where('person_id', $target->id)->whereIn('organization_id', $mine->pluck('organization_id'))->exists()) {
            throw new DomainException('Cả hai dòng đều từng thuộc một tổ chức. Kết thúc một tư cách thành viên trước khi gộp.');
        }

        return $source->user_id === null ? [] : $mine->modelKeys();
    }
}
