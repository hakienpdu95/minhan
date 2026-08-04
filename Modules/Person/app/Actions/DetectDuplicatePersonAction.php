<?php

namespace Modules\Person\Actions;

use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Person\Models\Person;

/**
 * SRS01-FR-ID-002, SRS01-BR-008 (GAP_ANALYSIS_v1.0.md §3.3 ID-05): chỉ CẢNH BÁO
 * nghi trùng, KHÔNG tự merge — merge luôn cần human review. OPEN-IAM-04 chưa
 * chốt rule chống trùng chính thức; tạm dùng match theo email HOẶC
 * (phone + national_id_hash) — an toàn hơn match đơn lẻ theo tên.
 */
class DetectDuplicatePersonAction
{
    use AsAction;

    /** @return Collection<int, Person> candidate trùng (rỗng nếu không có). */
    public function handle(Person $person): Collection
    {
        return Person::query()
            ->where('id', '!=', $person->id)
            ->where('status', '!=', 'archived')
            ->where(function ($q) use ($person) {
                if ($person->email) {
                    $q->orWhere('email', $person->email);
                }
                if ($person->national_id_hash) {
                    $q->orWhere('national_id_hash', $person->national_id_hash);
                }
                if ($person->phone) {
                    $q->orWhere('phone', $person->phone);
                }
            })
            ->get();
    }
}
