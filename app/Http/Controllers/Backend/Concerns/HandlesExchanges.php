<?php

namespace App\Http\Controllers\Backend\Concerns;

use App\Enums\ExchangeStatus;
use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;

/** Phần chung của hai trang trao đổi giữa hai tổ chức: ai thuộc bên nào, được bấm gì. */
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
     * @return array{respond: bool, cancel: bool, received: bool}
     */
    private function actions(Model $request, string $send, string $respond): array
    {
        [$user, $own] = [request()->user(), $this->organizationId()];
        $sender   = $user->can($send) && ($own === null || $own === $request->organization_id);
        $receiver = $user->can($respond) && ($own === null || $own === $request->provider_id);

        return [
            'received' => $receiver,
            'respond'  => $receiver && $request->status === ExchangeStatus::Pending && $request->sent_by !== $user->id,
            'cancel'   => ($sender && $request->status === ExchangeStatus::Pending) || (($sender || $receiver) && $request->status === ExchangeStatus::Accepted),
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
