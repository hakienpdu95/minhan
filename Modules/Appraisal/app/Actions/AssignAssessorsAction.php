<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Data\AssignAssessorsData;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Support\CycleCandidates;

/** Hồ sơ vị trí và khung lấy theo vị trí từng người đang giữ. Vướng một người thì không giao ai, để không phải đoán đã giao được những ai. */
class AssignAssessorsAction
{
    use AsAction;

    /** @return array{created: int, skipped: int} */
    public function handle(AppraisalCycle $cycle, AssignAssessorsData $data): array
    {
        $sources = array_filter([
            AssessmentMethod::Manager->value => $data->manager_person_id,
            AssessmentMethod::Expert->value  => $data->expert_person_id,
            AssessmentMethod::Self->value    => $data->self ? 'self' : null,
        ]);
        if ($sources === []) {
            throw new \DomainException('Vui lòng chọn ít nhất một người chấm.');
        }
        if ($data->manager_person_id !== null && $data->manager_person_id === $data->expert_person_id) {
            throw new \DomainException('Quản lý và chuyên gia phải là hai người khác nhau, nếu không ý kiến của một người bị tính hai lần.');
        }
        $candidates = CycleCandidates::subjects($cycle);

        return DB::transaction(function () use ($cycle, $data, $sources, $candidates) {
            AppraisalCycle::whereKey($cycle->id)->lockForUpdate()->first();
            $given = $cycle->assignments()->with('form')->get()->reject(fn ($a) => $a->form?->status === AppraisalFormStatus::Voided)
                ->keyBy(fn ($a) => "{$a->subject_person_id}|{$a->assessor_person_id}|{$a->assessment_method->value}");
            $created = $skipped = 0;

            foreach ($data->subject_person_ids as $personId) {
                $person = $candidates->get($personId) ?? throw new \DomainException('Có người được chọn không thuộc đơn vị của đợt đánh giá.');
                if ($person->blocked !== null) {
                    throw new \DomainException("{$person->name}: {$person->blocked}.");
                }
                foreach ($sources as $method => $assessor) {
                    $assessorId = $assessor === 'self' ? $personId : $assessor;
                    if ($given->has("{$personId}|{$assessorId}|{$method}")) {
                        $skipped++;
                        continue;
                    }
                    try {
                        app(StoreAppraisalAssignmentAction::class)->handle($cycle, new StoreAppraisalAssignmentData($personId, $assessorId, $person->profileId, $method, $person->frameworkId, $data->due_date));
                    } catch (\DomainException $e) {
                        throw new \DomainException("{$person->name}: {$e->getMessage()}");
                    }
                    $created++;
                }
            }

            return compact('created', 'skipped');
        });
    }
}
