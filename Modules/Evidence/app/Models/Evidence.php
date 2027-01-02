<?php

namespace Modules\Evidence\Models;

use App\Enums\PermissionEnum;
use App\Models\Concerns\FollowsSyntheticOrigin;
use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceScanResult;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Observers\EvidenceObserver;

#[ObservedBy(EvidenceObserver::class)]
class Evidence extends Model
{
    use FollowsSyntheticOrigin;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'evidences';

    protected $fillable = [
        'person_id',
        'organization_id',
        'evidence_source_id',
        'title',
        'description',
        'submitted_by',
        'evidence_category',
        'intake_status',
        'received_at',
        'effective_from',
        'effective_to',
        'resubmitted_from_evidence_id',
    ];

    protected function casts(): array
    {
        return [
            'intake_status'     => EvidenceIntakeStatus::class,
            'evidence_category' => EvidenceCategory::class,
            'received_at'    => 'datetime',
            'effective_from' => 'datetime',
            'effective_to'   => 'datetime',
            'is_synthetic'   => 'boolean',
        ];
    }

    protected function syntheticOrigin(): array
    {
        return [$this->person_id, $this->organization_id];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** Đơn vị được nộp cho. Đơn vị khác không thấy và không viện dẫn được. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Tài khoản đã nộp; khác chủ minh chứng khi đơn vị nộp thay. */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(EvidenceSource::class, 'evidence_source_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(EvidenceFile::class);
    }

    /** Trạng thái tiếp nhận kèm kết quả quét: "đúng định dạng" không có nghĩa là an toàn. */
    public function intakeLabel(): string
    {
        return $this->intake_status->label() . match (true) {
            $this->intake_status !== EvidenceIntakeStatus::FormatChecked => '',
            $this->files->isEmpty()                                      => ', không có tệp',
            $this->isScannedClean()                                      => ', đã quét mã độc',
            default                                                      => ', chưa quét virus tự động',
        };
    }

    public function intakeBadge(): string
    {
        return $this->intake_status === EvidenceIntakeStatus::FormatChecked && ! $this->isScannedClean() ? 'badge-warning' : $this->intake_status->badgeClass();
    }

    private function isScannedClean(): bool
    {
        return $this->files->isNotEmpty() && $this->files->every(fn (EvidenceFile $file) => $file->latestScan?->scan_result === EvidenceScanResult::Clean);
    }

    public function verification(): HasOne
    {
        return $this->hasOne(EvidenceVerification::class);
    }

    /** Đã xác minh và chưa bị thu hồi hay hết hạn, nên được dùng làm căn cứ chấm điểm. */
    public function isUsableForScoring(): bool
    {
        return in_array($this->verification?->verification_status, [EvidenceVerificationStatus::Verified, EvidenceVerificationStatus::PartiallyVerified], true);
    }

    /** Có ít nhất một tiêu chí được người xác minh đồng ý. */
    public function isMapped(): bool
    {
        return $this->criterionMappings()->where('status', EvidenceCriterionMappingStatus::Confirmed)->exists();
    }

    /** Không còn giá trị nên nộp được bản thay thế: bị từ chối, thu hồi hoặc hết hạn. */
    public function isReplaceable(): bool
    {
        return in_array($this->verification?->verification_status, [EvidenceVerificationStatus::Rejected, EvidenceVerificationStatus::Revoked, EvidenceVerificationStatus::Expired], true);
    }

    /** Chính chủ đã thu hồi thì là quyết định cuối: không ai xác minh lại được, muốn dùng tiếp phải nộp bản mới. Đọc từ lịch sử trạng thái, không cần cột riêng. */
    public function isWithdrawnByOwner(): bool
    {
        $owner = $this->person?->canonical()->user_id;

        return $owner !== null && $this->stateTransitions()->where('to_status', EvidenceVerificationStatus::Revoked->value)->where('transitioned_by', $owner)->exists();
    }

    /**
     * Minh chứng trong phạm vi của người đánh giá: nộp cho đơn vị mình, hoặc của người mình được giao chấm trong đợt của đúng đơn vị nhận.
     * Chỉ xét phạm vi, không xét quyền và đồng ý: nơi gọi phải tự kiểm tra quyền trước, xem nội dung thì dùng visibleTo(). Quản trị cao nhất chỉ qua được bước đó khi đang mở truy cập khẩn cấp.
     */
    public function scopeReviewableBy(Builder $query, User $user): void
    {
        if ($user->hasRole('super-admin')) {
            return;
        }
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $own) => $own->where('evidences.organization_id', $user->current_organization_id)
                ->whereIn('person_id', Person::activeIn($user->current_organization_id)->select('persons.id')))
            ->orWhereIn('person_id', AppraisalAssignment::query()->whereIn('assessor_person_id', Person::groupOf($user->person?->id))
                ->whereHas('cycle', fn (Builder $cycle) => $cycle->whereColumn('appraisal_cycles.organization_id', 'evidences.organization_id'))
                ->whereHas('form', fn (Builder $form) => $form->where('status', '!=', AppraisalFormStatus::Voided))->select('subject_person_id')));
    }

    public function isReviewableBy(User $user): bool
    {
        return self::query()->whereKey($this->getKey())->reviewableBy($user)->exists();
    }

    /** Người này đã nộp thay và còn quyền nộp thay trong đơn vị: theo dõi và trả lời câu hỏi được, không xác minh được. */
    public function isSubmittedFor(User $user): bool
    {
        return $this->submitted_by === $user->id && $user->checkPermissionTo(PermissionEnum::EVIDENCE_SUBMIT_FOR->value) && $this->isReviewableBy($user);
    }

    /** Người xác minh đang hỏi thêm, chờ trả lời. */
    public function scopeNeedsReply(Builder $query): void
    {
        $query->whereHas('clarificationRequests', fn (Builder $q) => $q->where('status', ClarificationRequestStatus::Open));
    }

    /** Của chính mình, không còn giá trị và chưa nộp bản thay. Tự mình thu hồi là quyết định của mình, không phải việc còn nợ. */
    public function scopeNeedsResubmit(Builder $query, User $user): void
    {
        $query->whereIn('evidences.person_id', Person::groupOf($user->person?->id))->whereDoesntHave('resubmissions')
            ->whereHas('verification', fn (Builder $q) => $q->whereIn('verification_status', [EvidenceVerificationStatus::Rejected, EvidenceVerificationStatus::Expired, EvidenceVerificationStatus::Revoked]))
            ->whereDoesntHave('stateTransitions', fn (Builder $q) => $q->where('to_status', EvidenceVerificationStatus::Revoked)->where('transitioned_by', $user->id));
    }

    /** Minh chứng của chính mình và minh chứng mình nộp thay người khác (người đó còn đồng ý). */
    public function scopeHandledBy(Builder $query, User $user): void
    {
        $mine = Person::groupOf($user->person?->id);
        $user->checkPermissionTo(PermissionEnum::EVIDENCE_SUBMIT_FOR->value)
            ? $query->where(fn (Builder $q) => $q->whereIn('evidences.person_id', $mine)->orWhere(fn (Builder $w) => $w->where('submitted_by', $user->id)->visibleTo($user)))
            : $query->whereIn('evidences.person_id', $mine);
    }

    /** Trong phạm vi và chủ minh chứng còn đồng ý. Áp dụng cho mọi người trừ chính chủ, kể cả quản trị cao nhất. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        TwinConsent::limit($query->reviewableBy($user), 'evidences.person_id', 'evidences.organization_id');
    }

    public function assertConsent(): void
    {
        TwinConsent::assert($this->person_id, $this->organization_id);
    }

    /** Các dòng hồ sơ cùng một người có minh chứng nộp cho đơn vị này nhưng chưa được đồng ý. @return list<string> */
    public static function rowsMissingConsent(string $personId, string $organizationId): array
    {
        return self::query()->whereIn('person_id', Person::groupOf($personId))->where('organization_id', $organizationId)->distinct()->pluck('person_id')
            ->reject(fn (string $row) => TwinConsent::allows($row, $organizationId))->values()->all();
    }

    public function assertReadableBy(User $user): void
    {
        TwinConsent::assertReadable($user, $this->person_id, $this->organization_id);
    }

    public function stateTransitions(): HasMany
    {
        return $this->hasMany(EvidenceStateTransition::class);
    }

    public function clarificationRequests(): HasMany
    {
        return $this->hasMany(EvidenceClarificationRequest::class);
    }

    public function criterionMappings(): HasMany
    {
        return $this->hasMany(EvidenceCriterionMapping::class);
    }

    public function resubmittedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'resubmitted_from_evidence_id');
    }

    public function resubmissions(): HasMany
    {
        return $this->hasMany(self::class, 'resubmitted_from_evidence_id');
    }
}
