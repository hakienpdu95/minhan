<?php

namespace Modules\Evidence\Actions;

use App\Models\Person;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Data\UploadEvidenceFileData;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceSourceCategory;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceSource;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;

class UploadEvidenceFileAction
{
    use AsAction;

    /** $person là chủ minh chứng, $submitter là người nộp; ai được nộp thay do từng tổ chức đặt, xem EvidenceSubmissionPolicy. */
    public function handle(Person $person, UploadEvidenceFileData $data, ?User $submitter = null): Evidence
    {
        $submitter ??= $person->user;
        if (! EvidenceSubmissionPolicy::allows($submitter, $person)) {
            throw new DomainException('Tổ chức chỉ cho chính chủ nộp minh chứng của mình.');
        }
        $resubmittedFromId = $this->resolveResubmittedFrom($person, $data->resubmitted_from_evidence_id);

        return DB::transaction(function () use ($person, $data, $resubmittedFromId, $submitter) {
            $source = EvidenceSource::create([
                'source_category'    => $data->source_category,
                'provider_person_id' => $data->source_category === EvidenceSourceCategory::SelfDeclared->value
                    ? $person->id
                    : null,
            ]);

            $evidence = Evidence::create([
                'person_id'                     => $person->id,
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

            ActivityLogger::record('evidence', 'uploaded', $evidence, ['files' => $evidence->files()->count(), 'resubmitted_from' => $resubmittedFromId]);

            return $evidence;
        });
    }

    private function resolveResubmittedFrom(Person $person, ?string $evidenceId): ?string
    {
        if ($evidenceId === null) {
            return null;
        }

        $original = Evidence::with('verification')
            ->where('id', $evidenceId)
            ->whereIn('person_id', $person->groupIds())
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
