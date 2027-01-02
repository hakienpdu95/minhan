<?php

namespace App\Services\Dashboard;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Services\AssessmentFlow;
use Illuminate\Support\Collection;
use App\Enums\AuditResult;
use Modules\ActivityLog\Models\ActivityLog;

/** Trang chủ: việc đang chờ người này và, với người được đọc nhật ký, các hoạt động gần đây trong phạm vi của họ. */
class DashboardService
{
    public function __construct(private readonly CollectionTodos $todos, private readonly AssessmentFlow $assessment) {}

    public function getData(User $user): array
    {
        return [
            'action_feed'     => [...$this->todos->for($user), ...$this->assessmentTodos($user)],
            'recent_activity' => ActivityLog::mayRead($user) ? $this->recentActivity($user) : null,
            'primary_role'    => $user->getRoleNames()->first() ?? RoleEnum::Regulator->value,
        ];
    }

    /** @return list<array{type: string, title: string, subtitle: string, link: string, badge: string, badge_color: string}> */
    private function assessmentTodos(User $user): array
    {
        return array_map(fn (array $todo) => [
            'type' => $todo['late'] ? 'task_overdue' : 'workflow_approval', 'title' => $todo['title'], 'subtitle' => "Đánh giá năng lực, bước {$todo['step']}",
            'link' => $todo['url'], 'badge' => $todo['late'] ? 'Quá hạn' : 'Cần làm', 'badge_color' => $todo['late'] ? 'error' : 'info',
        ], $this->assessment->todos($user));
    }

    private function recentActivity(User $user): Collection
    {
        // Lần bị từ chối quyền chỉ là mã quyền, để ở trang nhật ký; bảng này chỉ kể việc đã làm.
        return ActivityLog::result(AuditResult::Allowed)->readableBy($user)
            ->with('causer:id,name')
            ->orderByDesc('created_at')
            ->limit(8)
            ->get(['id', 'description', 'subject_type', 'event', 'causer_id', 'causer_type', 'created_at', 'organization_id']);
    }
}
