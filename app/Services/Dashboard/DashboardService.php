<?php

namespace App\Services\Dashboard;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\Employee\Enums\EmployeeStatus;
use Modules\Employee\Models\Employee;

/**
 * Các thẻ KPI/action-feed dựa trên Lead/Task/Leave/Recruitment/WorkflowAutomation đã
 * bị gỡ cùng các module đó (cleanup/remove-non-competency-modules) — chỉ còn thẻ dựa
 * trên Employee (giữ lại) và Recent Activity (ActivityLog, giữ lại). actionFeed() tạm
 * rỗng cho tới khi có nguồn dữ liệu mới (Competency/TCD) để build lại action feed.
 */
class DashboardService
{
    public function getData(User $user): array
    {
        $orgId       = TenantContext::getOrganizationId();
        $primaryRole = $user->getRoleNames()->first() ?? RoleEnum::VIEWER->value;

        return [
            'kpi_cards'       => $this->kpiCards($orgId),
            'action_feed'     => [],
            'recent_activity' => $this->recentActivity($orgId),
            'primary_role'    => $primaryRole,
        ];
    }

    // ── KPI Cards ─────────────────────────────────────────────────────────────

    private function kpiCards(?int $orgId): array
    {
        return [
            $this->cardEmployeesActive($orgId),
        ];
    }

    // ── Card builders ─────────────────────────────────────────────────────────

    private function cardEmployeesActive(?int $orgId): array
    {
        $count = Employee::where('organization_id', $orgId)
            ->whereIn('status', [
                EmployeeStatus::Active->value,
                EmployeeStatus::Probation->value,
                EmployeeStatus::OnLeave->value,
            ])
            ->count();

        return [
            'id'     => 'employees_active',
            'label'  => 'Nhân viên hoạt động',
            'value'  => $count,
            'icon'   => 'employees',
            'color'  => 'success',
            'urgent' => false,
            'link'   => route('backend.employees.index'),
            'hint'   => 'Active + Thử việc + Đang nghỉ phép',
        ];
    }

    // ── Recent Activity ───────────────────────────────────────────────────────

    private function recentActivity(?int $orgId): Collection
    {
        return ActivityLog::where(function ($q) use ($orgId) {
                $q->where('organization_id', $orgId)
                  ->orWhereNull('organization_id');
            })
            ->with('causer:id,name')
            ->orderByDesc('created_at')
            ->limit(8)
            ->get(['id', 'description', 'subject_type', 'event', 'causer_id', 'causer_type', 'created_at', 'organization_id']);
    }
}
