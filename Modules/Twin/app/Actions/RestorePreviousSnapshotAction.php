<?php

namespace Modules\Twin\Actions;

use App\Models\Membership;
use App\Support\TwinConsent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Twin\Enums\TwinSnapshotStatus;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinSnapshotContext;
use Modules\Twin\Models\TwinSnapshotInput;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Models\TwinUpdateEvent;
use Modules\Twin\Support\SnapshotHash;

/**
 * Hủy phiếu duy nhất của một đợt thì quay về kết quả của đợt liền trước, bằng một bản chụp mới. Chỉ quay về khi kết quả đó vẫn còn đứng vững:
 * phiếu còn nguyên, minh chứng còn hiệu lực, không bị đánh dấu cần xác minh lại. Không thì trả null để nơi gọi ghi "Chưa đủ dữ liệu".
 */
class RestorePreviousSnapshotAction
{
    use AsAction;

    public function handle(TwinStateNode $node, string $voidedCycleId, TwinUpdateEvent $event): ?TwinSnapshot
    {
        $node->loadMissing(['currentSnapshot', 'person']);
        $current  = $node->currentSnapshot;
        $previous = $this->previousResult($current, $voidedCycleId);
        if ($previous === null || ! TwinConsent::allows($node->person_id, $node->organization_id) || ! $this->stillValid($previous)) {
            return null;
        }

        return DB::transaction(function () use ($node, $current, $previous, $event) {
            $restored = $previous->replicate(['snapshot_hash'])->fill([
                'predecessor_snapshot_id' => $current->id,
                'version_number'          => $current->version_number + 1,
                'trigger_event_id'        => $event->id,
                'hash_version'            => SnapshotHash::VERSION,
                'status'                  => TwinSnapshotStatus::Active->value,
            ]);
            $inputs = $previous->inputs()->get()->toBase()->map(fn (TwinSnapshotInput $input) => $input->replicate(['snapshot_id']));
            $restored->snapshot_hash = SnapshotHash::of($restored, $inputs, $current->snapshot_hash);
            $restored->save();
            $restored->inputs()->saveMany($inputs);
            TwinSnapshotContext::create([
                'snapshot_id'                  => $restored->id,
                'organization_relationship_id' => Membership::whereIn('person_id', $node->person->groupIds())->where('organization_id', $node->organization_id)->activeNow()->value('id'),
            ]);
            $current->update(['status' => TwinSnapshotStatus::Superseded->value]);
            $node->update(['current_snapshot_id' => $restored->id]);
            ActivityLogger::record('twin', 'snapshot.restored', $restored, ['person_id' => $node->person_id, 'competency_id' => $node->competency_id, 'version' => $restored->version_number, 'restored_version' => $previous->version_number]);

            return $restored;
        });
    }

    /** Bản gần nhất không dựa vào đợt vừa bị hủy phiếu. Bản đó không còn dùng được thì dừng, không lùi xa hơn. */
    private function previousResult(TwinSnapshot $current, string $voidedCycleId): ?TwinSnapshot
    {
        for ($snapshot = $current->predecessor; $snapshot !== null; $snapshot = $snapshot->predecessor) {
            $results = $this->results($snapshot);
            if ($results->isNotEmpty() && ! $results->contains(fn (AppraisalCriterionResult $row) => $row->form->assignment->cycle_id === $voidedCycleId)) {
                return $snapshot;
            }
        }

        return null;
    }

    private function stillValid(TwinSnapshot $snapshot): bool
    {
        return $snapshot->levelValue() !== null && ! $snapshot->has_invalidated_inputs
            && $this->results($snapshot)->every(fn (AppraisalCriterionResult $row) => $row->form->deleted_at === null && $row->form->status === AppraisalFormStatus::Completed
                && $row->resultEvidences->whereNotNull('mapping_id')->every(fn ($cited) => $cited->mapping !== null && $this->evidenceHolds($cited->mapping)));
    }

    private function evidenceHolds(EvidenceCriterionMapping $mapping): bool
    {
        $expiry = $mapping->evidence?->verification?->expiry_date;

        return $mapping->status === EvidenceCriterionMappingStatus::Confirmed && $mapping->evidence?->isUsableForScoring() && ($expiry === null || $expiry->gte(today()));
    }

    /** @return Collection<int, AppraisalCriterionResult> */
    private function results(TwinSnapshot $snapshot): Collection
    {
        return AppraisalCriterionResult::whereIn('id', $snapshot->inputs()->select('reference_id'))
            ->with(['form' => fn ($q) => $q->withTrashed(), 'form.assignment' => fn ($q) => $q->withTrashed(), 'resultEvidences.mapping.evidence.verification'])->get()->toBase();
    }
}
