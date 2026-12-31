<?php

namespace App\Http\Controllers\Backend\Concerns;

use App\Enums\ExchangeStatus;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** Phần chung của trang trao đổi giữa hai tổ chức: ai thuộc bên nào, được bấm gì. */
trait HandlesExchanges
{
    /** null = super-admin, thao tác được cho mọi tổ chức. */
    private function organizationId(): ?string
    {
        if (AreaScope::allOrganizations(request()->user())) {
            return null;
        }
        abort_unless(TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        return TenantContext::getOrganizationId();
    }

    /**
     * @param  string  $send  quyền của bên gửi
     * @param  string  $respond  quyền của bên nhận
     * @param  string  $approve  quyền duyệt nội bộ của bên gửi
     * @return array<string, bool>
     */
    private function actions(Model $request, string $send, string $respond, string $approve): array
    {
        [$user, $own] = [request()->user(), $this->organizationId()];
        // Đơn nâng cao chỉ hai bên trong đơn thao tác, super-admin không làm thay.
        $any      = $own === null && ! $request->isUpskilling();
        $sender   = $user->can($send) && ($any || $own === $request->organization_id);
        $receiver = $user->can($respond) && $request->sent_at !== null && ($any || $own === $request->provider_id);
        $status   = $request->status;

        return [
            'received' => $receiver,
            'respond'  => $receiver && $status === ExchangeStatus::Sent && $request->sent_by !== $user->id,
            'start'    => $receiver && $status === ExchangeStatus::Accepted,
            'complete' => $receiver && in_array($status, ExchangeStatus::RUNNING, true),
            'submit'   => $sender && $status === ExchangeStatus::Draft && $request->sent_by === $user->id,
            'approve'  => $status === ExchangeStatus::PendingApproval && $own === $request->organization_id && $user->can($approve) && $request->sent_by !== $user->id,
            'cancel'   => ($sender && in_array($status, [...ExchangeStatus::INTERNAL, ExchangeStatus::Sent], true)) || (($sender || $receiver) && in_array($status, ExchangeStatus::RUNNING, true)),
        ];
    }

    private function note(bool $required = false): ?string
    {
        return request()->validate(['note' => [$required ? 'required' : 'nullable', 'string', 'max:500']],
            ['note.required' => 'Nêu lý do.', 'note.max' => 'Tối đa 500 ký tự.'])['note'] ?? null;
    }

    private function attempt(Closure $action, string $message, ?string $next = null): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return ($next ? redirect($next) : back())->with('success', $message);
    }
}
