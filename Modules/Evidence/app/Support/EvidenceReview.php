<?php

namespace Modules\Evidence\Support;

use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Collection;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalResultEvidence;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus as Status;
use Modules\Evidence\Models\Evidence;
use Modules\Twin\Models\TwinStateNode;

/** Trả lời hai câu trên trang chi tiết minh chứng: có dùng để chấm được không, và đang ảnh hưởng tới kết quả nào. */
final class EvidenceReview
{
    /** @return object{tone: string, headline: string, next: ?string} tone: success, warning hoặc error */
    public static function standing(Evidence $evidence, bool $isOwner, bool $canVerify): object
    {
        $check  = $evidence->verification;
        $until  = $check?->expiry_date?->format('d/m/Y');
        $mapped = $evidence->criterionMappings->contains('status', EvidenceCriterionMappingStatus::Confirmed);
        $asked  = $evidence->clarificationRequests->contains('status', ClarificationRequestStatus::Open);
        $again  = $evidence->resubmissions->isNotEmpty() ? 'Đã có bản thay thế.' : null;

        [$tone, $headline, $next] = match (true) {
            $evidence->intake_status === EvidenceIntakeStatus::RejectedMalware => ['error', 'Không dùng được: tệp sai định dạng hoặc có mã độc.', $isOwner ? 'Nộp một minh chứng mới với tệp khác.' : null],
            $check?->verification_status === Status::Expired  => ['error', 'Không còn dùng để chấm được: đã hết hiệu lực' . ($check->expiry_date?->isPast() ? " từ ngày {$until}" : '') . '.',
                $again ?? ($isOwner ? 'Nộp bản còn hiệu lực để thay thế.' : ($canVerify ? 'Nếu nội dung vẫn đúng, xác minh lại với hạn mới. Nếu không, chờ chủ minh chứng nộp bản thay thế.' : 'Chờ người xác minh gia hạn hoặc chủ minh chứng nộp bản thay thế.'))],
            $check?->verification_status === Status::Revoked  => ['error', $evidence->isWithdrawnByOwner() ? 'Không dùng để chấm được: chủ minh chứng đã thu hồi.' : 'Không dùng để chấm được: người xác minh đã thu hồi.',
                $again ?? ($evidence->isWithdrawnByOwner() ? 'Minh chứng này không xác minh lại được; muốn dùng lại phải nộp bản mới.' : ($isOwner ? 'Nộp bản khác nếu cần.' : null))],
            $check?->verification_status === Status::Rejected => ['error', 'Không dùng để chấm được: người xác minh không chấp nhận.', $again ?? ($isOwner ? 'Sửa theo lý do trên rồi nộp lại.' : null)],
            $evidence->isUsableForScoring() && ! $mapped      => ['warning', 'Đã xác minh nhưng chưa dùng để chấm được: chưa có tiêu chí năng lực nào được xác nhận.', $canVerify ? 'Đồng ý hoặc gắn tiêu chí ở phần bên dưới.' : 'Chờ người xác minh xác nhận tiêu chí.'],
            $evidence->isUsableForScoring()                   => ['success', ($check->verification_status === Status::PartiallyVerified ? 'Dùng để chấm được, mới xác minh một phần' : 'Dùng để chấm được') . ($until ? ", đến hết ngày {$until}." : '.'), null],
            $evidence->intake_status->isProcessing()          => ['warning', 'Chưa dùng để chấm được: hệ thống đang kiểm tra tệp.', null],
            $asked                                            => ['warning', 'Chưa dùng để chấm được: đang chờ bổ sung thông tin.', $isOwner ? 'Trả lời yêu cầu bên dưới.' : 'Chờ người nộp trả lời yêu cầu bên dưới.'],
            default                                           => ['warning', 'Chưa dùng để chấm được: đang chờ xác minh.', $isOwner ? 'Người xác minh của đơn vị sẽ duyệt. Bạn chưa cần làm gì.' : ($canVerify ? 'Xem tệp và tiêu chí, rồi ra quyết định.' : 'Chờ người xác minh của đơn vị duyệt.')],
        };

        return (object) compact('tone', 'headline', 'next');
    }

    /**
     * Minh chứng đã đi tới đâu trên đường từ lúc nộp đến lúc dùng để chấm.
     *
     * @return list<array{0: string, 1: string, 2: string}> tên bước, trạng thái (done, now, fail, todo), ghi chú
     */
    public static function steps(Evidence $evidence, bool $isUsed): array
    {
        $check  = $evidence->verification?->verification_status;
        $mapped = $evidence->criterionMappings->contains('status', EvidenceCriterionMappingStatus::Confirmed);
        $file   = match (true) {
            $evidence->intake_status === EvidenceIntakeStatus::RejectedMalware => ['fail', 'Tệp không hợp lệ'],
            $evidence->intake_status->isProcessing()                           => ['now', 'Đang kiểm tra'],
            $evidence->files->isEmpty()                                        => ['done', 'Không có tệp'],
            default                                                            => ['done', 'Đúng định dạng'],
        };
        $verified = match (true) {
            $evidence->isUsableForScoring()           => ['done', $check->label()],
            $check === null, $check === Status::Pending => [$file[0] === 'done' ? 'now' : 'todo', 'Đang chờ'],
            default                                   => ['fail', $check->label()],
        };

        return [
            ['Nộp', 'done', $evidence->received_at->format('d/m/Y')],
            ['Kiểm tra tệp', ...$file],
            ['Xác minh', ...$verified],
            ['Gắn năng lực', ...($mapped ? ['done', 'Đã đồng ý'] : [$verified[0] === 'done' ? 'now' : 'todo', 'Chưa có'])],
            ['Dùng để chấm', ...($isUsed ? ['done', 'Đã dùng'] : ['todo', 'Chưa dùng'])],
        ];
    }

    /**
     * Các năng lực đã chấm (phiếu đã chốt) dựa vào minh chứng này. Cấp chỉ đưa ra khi người xem mở được kết quả đó.
     *
     * @return Collection<int, object{competencyId: string, mappingIds: Collection, name: string, node: ?TwinStateNode, status: string, stale: bool}>
     */
    public static function usage(Evidence $evidence, User $user, bool $isOwner): Collection
    {
        $results = AppraisalResultEvidence::query()->whereIn('mapping_id', $evidence->criterionMappings->modelKeys())
            ->whereHas('criterionResult.form', fn ($q) => $q->where('status', AppraisalFormStatus::Completed))
            ->with(['criterionResult.form', 'mapping.criterion.proficiencyLevel.competencyVersion.competency'])->get()
            ->groupBy(fn (AppraisalResultEvidence $used) => $used->mapping->criterion->proficiencyLevel->competencyVersion->competency_id);
        $nodes = $results->isEmpty() ? collect() : TwinStateNode::query()->official()->when(! $isOwner, fn ($q) => $q->consented())
            ->where('twin_state_nodes.organization_id', $evidence->organization_id)->whereIn('twin_state_nodes.person_id', Person::groupOf($evidence->person_id))->whereIn('twin_state_nodes.competency_id', $results->keys())
            ->with(['currentSnapshot.proficiencyLevel', 'currentSnapshot.inputs'])->get()->filter(fn (TwinStateNode $n) => $user->can('view', $n))->keyBy('competency_id');

        return $results->map(function (Collection $used, string $competencyId) use ($nodes) {
            $node    = $nodes->get($competencyId);
            $current = $node?->currentSnapshot;
            $basis   = $current !== null && $current->inputs->pluck('reference_id')->intersect($used->pluck('criterion_result_id'))->isNotEmpty();
            $stale   = $basis && $current->has_invalidated_inputs;

            return (object) [
                'competencyId' => $competencyId, 'mappingIds' => $used->pluck('mapping_id')->unique(),
                'name' => $used[0]->mapping->criterion->proficiencyLevel->competencyVersion->competency->name, 'node' => $node, 'stale' => $stale,
                'status' => match (true) {
                    $current === null => 'Đã dùng trong phiếu đã chốt.',
                    $stale            => "Kết quả {$current->levelLabel()} dựa vào minh chứng này, đang cần chấm lại.",
                    $basis            => "Là căn cứ của kết quả {$current->levelLabel()} hiện nay.",
                    default           => 'Đã có kết quả mới hơn, không còn dựa vào minh chứng này.',
                },
            ];
        })->values();
    }
}
