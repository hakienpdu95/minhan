<?php

namespace Modules\Evidence\Actions;

use App\Models\Person;
use App\Models\User;
use App\Support\TwinConsent;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Data\StoreEvidenceCriterionMappingData;
use Modules\Evidence\Data\UploadEvidenceFileData;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceSourceCategory;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceSource;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\Evidence\Support\SubmissionGuide;

class UploadEvidenceFileAction
{
    use AsAction;

    /**
     * $person là chủ minh chứng, $submitter là người nộp; ai được nộp thay do từng tổ chức đặt, xem EvidenceSubmissionPolicy.
     * Minh chứng luôn nộp cho một đơn vị mà chủ minh chứng đang thuộc. Thuộc nhiều đơn vị thì phải nói rõ nộp cho đơn vị nào.
     */
    public function handle(Person $person, UploadEvidenceFileData $data, ?User $submitter = null): Evidence
    {
        $submitter     ??= $person->user;
        $organizationId = $this->organizationFor($person, $data->organization_id);
        if (! EvidenceSubmissionPolicy::allows($submitter, $person, $organizationId)) {
            throw new DomainException('Tổ chức chỉ cho chính chủ nộp minh chứng của mình.');
        }
        TwinConsent::assert($person->id, $organizationId);
        if ($data->criterion_id !== null && ! SubmissionGuide::covers($person->groupIds(), $organizationId, $data->criterion_id)) {
            throw new DomainException('Năng lực đã chọn không thuộc yêu cầu của vị trí đang giữ. Hãy chọn lại hoặc để trống.');
        }
        $resubmittedFromId = $this->resolveResubmittedFrom($person, $organizationId, $data->resubmitted_from_evidence_id);

        return DB::transaction(function () use ($person, $organizationId, $data, $resubmittedFromId, $submitter) {
            $source = EvidenceSource::create([
                'source_category'    => $data->source_category,
                'provider_person_id' => $data->source_category === EvidenceSourceCategory::SelfDeclared->value
                    ? $person->id
                    : null,
            ]);

            $evidence = Evidence::create([
                'person_id'                     => $person->id,
                'organization_id'               => $organizationId,
                'evidence_source_id'             => $source->id,
                'title'                           => $data->title,
                'submitted_by'                    => $submitter?->id,
                'evidence_category'               => $data->evidence_category,
                'intake_status'                   => EvidenceIntakeStatus::Unchecked->value,
                'received_at'                     => now(),
                'resubmitted_from_evidence_id'     => $resubmittedFromId,
            ]);

            foreach ($data->files as $upload) {
                AttachEvidenceFileAction::run($evidence, $upload);
            }

            // Chỉ là đề xuất của người nộp: dùng được để chấm sau khi người xác minh đồng ý.
            if ($data->criterion_id !== null) {
                app(StoreEvidenceCriterionMappingAction::class)->handle($evidence, $submitter, new StoreEvidenceCriterionMappingData($data->criterion_id));
            }

            ActivityLogger::record('evidence', 'uploaded', $evidence, ['files' => $evidence->files()->count(), 'resubmitted_from' => $resubmittedFromId]);

            return $evidence;
        });
    }

    private function organizationFor(Person $person, ?string $chosen): string
    {
        $organizations = $person->currentOrganizations()->modelKeys();

        return match (true) {
            $organizations === []                                          => throw new DomainException('Người này chưa thuộc đơn vị nào nên chưa nộp minh chứng được.'),
            $chosen !== null && ! in_array($chosen, $organizations, true)   => throw new DomainException('Chủ minh chứng không thuộc đơn vị đã chọn.'),
            $chosen === null && count($organizations) > 1                   => throw new DomainException('Người này thuộc nhiều đơn vị. Hãy chọn đơn vị nhận minh chứng.'),
            default                                                        => $chosen ?? $organizations[0],
        };
    }

    private function resolveResubmittedFrom(Person $person, string $organizationId, ?string $evidenceId): ?string
    {
        if ($evidenceId === null) {
            return null;
        }

        $original = Evidence::with('verification')
            ->where('id', $evidenceId)
            ->whereIn('person_id', $person->groupIds())
            ->where('organization_id', $organizationId)
            ->first();

        $rejectable = [EvidenceVerificationStatus::Rejected->value, EvidenceVerificationStatus::Revoked->value];

        if (! $original || ! $original->verification || ! in_array($original->verification->verification_status->value, $rejectable, true)) {
            throw ValidationException::withMessages([
                'resubmitted_from_evidence_id' => 'Minh chứng gốc không hợp lệ để nộp lại.',
            ]);
        }

        return $original->id;
    }
}
