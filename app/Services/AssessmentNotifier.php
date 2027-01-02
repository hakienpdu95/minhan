<?php

namespace App\Services;

use App\Enums\AccountLifecycleStatus;
use App\Enums\PermissionEnum as P;
use App\Models\Person;
use App\Models\User;
use App\Notifications\PeriodNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Evidence\Models\Evidence;

/**
 * Ai nhận thông báo gì trong quy trình đánh giá năng lực. Nội dung chỉ có loại việc, số lượng và hạn: không tên người được đánh giá, tên minh chứng
 * hay điểm. Gọi từ controller, để lệnh tạo dữ liệu mẫu không sinh thông báo. Gửi hỏng thì ghi lỗi, không làm hỏng thao tác chính.
 */
class AssessmentNotifier
{
    /** Mỗi người chấm nhận một thông báo cho cả lần giao. @param Collection<int, AppraisalAssignment> $assignments */
    public function formsAssigned(Collection $assignments, User $actor): void
    {
        foreach ($assignments->load('form')->groupBy('assessor_person_id') as $personId => $own) {
            $due = $own->min('due_date');
            $url = $own->count() === 1 && $own[0]->form ? route('backend.appraisal-forms.show', $own[0]->form) : route('backend.appraisal-forms.index', ['st' => 'draft']);
            $this->send($this->accountsOf($personId)->where('id', '!=', $actor->id), 'appraisal_assigned', "Bạn có {$own->count()} phiếu đánh giá mới", $due ? "Chấm xong trước ngày {$due->format('d/m/Y')}." : 'Mở phiếu để chấm.',
                $url, 'info', ['cycle_id' => $own[0]->cycle_id, 'forms' => $own->count()]);
        }
    }

    /** Báo cho chủ minh chứng, và cho người nộp thay vì chủ minh chứng có thể không có tài khoản. */
    public function clarificationAsked(Evidence $evidence, User $actor): void
    {
        $users = $this->accountsOf($evidence->person_id)->merge(User::withoutGlobalScopes()->whereKey($evidence->submitted_by)->where('status', AccountLifecycleStatus::Active)->get())->unique('id');
        $this->send($users->where('id', '!=', $actor->id)->values(), 'evidence_question', 'Một minh chứng cần bổ sung thông tin', 'Người xác minh đã hỏi thêm. Trả lời xong minh chứng mới được xem xét tiếp.',
            route('backend.evidences.show', $evidence), 'warning', ['evidence_id' => $evidence->id]);
    }

    /** Một đợt có thể có hàng chục phiếu: ai còn thông báo chưa đọc của đợt đó thì không gửi thêm. */
    public function formSubmitted(AppraisalForm $form, User $actor): void
    {
        $cycle = $form->assignment->cycle;
        $users = $this->managers($cycle->organization_id)->where('id', '!=', $actor->id)
            ->reject(fn (User $user) => $user->unreadNotifications()->where('data->type', 'appraisal_to_close')->where('data->meta->cycle_id', $cycle->id)->exists());
        $this->send($users->values(), 'appraisal_to_close', 'Có phiếu đánh giá chờ chốt', 'Kiểm tra rồi chốt để điểm được tính vào Bản sao số.', route('backend.appraisal-cycles.edit', $cycle), 'info', ['cycle_id' => $cycle->id]);
    }

    /** @return Collection<int, User> */
    private function accountsOf(string $personId): Collection
    {
        return User::withoutGlobalScopes()->whereIn('id', Person::whereIn('id', Person::groupOf($personId))->whereNotNull('user_id')->select('user_id'))->where('status', AccountLifecycleStatus::Active)->get();
    }

    /** Người quản lý đợt đánh giá của đúng đơn vị này. Vai trò gán theo đơn vị nên tra thẳng bảng gán. @return Collection<int, User> */
    private function managers(string $organizationId): Collection
    {
        return User::withoutGlobalScopes()->where('status', AccountLifecycleStatus::Active)->whereIn('id', DB::table('model_has_roles as granted')
            ->join('role_has_permissions as held', 'held.role_id', '=', 'granted.role_id')->join('permissions', 'permissions.id', '=', 'held.permission_id')
            ->whereIn('permissions.name', [P::APPRAISAL_MANAGE->value, P::APPRAISAL_MANAGE_OWN->value])->where('granted.model_type', (new User)->getMorphClass())
            ->where('granted.organization_id', $organizationId)->select('granted.model_id'))->get();
    }

    private function send(Collection $users, string $type, string $title, string $body, string $url, string $severity, array $meta): void
    {
        $users->isEmpty() || DB::afterCommit(fn () => rescue(fn () => Notification::send($users, new PeriodNotice($type, $title, $body, $url, $severity, $meta))));
    }
}
