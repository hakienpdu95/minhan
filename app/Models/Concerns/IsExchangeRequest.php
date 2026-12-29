<?php

namespace App\Models\Concerns;

use App\Enums\ExchangeStatus as Status;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Yêu cầu do organization_id gửi cho provider_id. Nội dung cố định từ lúc gửi; người trả lời phải khác người gửi.
 *
 * Hai tổ chức cùng xem một dòng nên không dùng BelongsToOrganization: mọi truy vấn cho người dùng phải qua involving().
 */
trait IsExchangeRequest
{
    use HasUuids;

    protected static function bootIsExchangeRequest(): void
    {
        static::saving(function (self $request) {
            if ($request->organization_id === $request->provider_id) {
                throw new DomainException('Không gửi yêu cầu cho chính tổ chức của mình.');
            }
            if ($request->responded_by !== null && $request->responded_by === $request->sent_by) {
                throw new DomainException('Người trả lời phải khác người gửi.');
            }
            if ($request->exists && $request->isDirty(self::DETAILS)) {
                throw new DomainException('Yêu cầu đã gửi thì không sửa nội dung. Hãy hủy và gửi lại.');
            }
        });
    }

    protected function initializeIsExchangeRequest(): void
    {
        $this->attributes += ['status' => Status::Pending->value, ...array_fill_keys(['responded_by', 'responded_at', 'response_note', 'closed_by', 'closed_note'], null)];
        $this->mergeFillable([...self::DETAILS, 'sent_by']);
        $this->mergeCasts(['status' => Status::class, 'quantity' => 'integer', 'responded_at' => 'datetime']);
    }

    /** @param  string|null  $organizationId  null = mọi tổ chức */
    public function scopeInvolving(Builder $query, ?string $organizationId): Builder
    {
        return $query->when($organizationId, fn ($q) => $q->where(fn ($w) => $w->where('organization_id', $organizationId)->orWhere('provider_id', $organizationId)));
    }

    public function accept(User $user, ?string $note = null): void
    {
        $this->respond(Status::Accepted, $user, $note);
    }

    public function reject(User $user, string $note): void
    {
        if (trim($note) === '') {
            throw new DomainException('Nêu lý do từ chối.');
        }
        $this->respond(Status::Rejected, $user, $note);
    }

    /** Bên gửi rút lại khi chưa ai trả lời; đã nhận rồi thì một trong hai bên hủy và phải nêu lý do. */
    public function cancel(User $user, ?string $note = null): void
    {
        $this->assertStatus(Status::Pending, Status::Accepted);
        if ($this->status === Status::Accepted && trim((string) $note) === '') {
            throw new DomainException('Bên kia đã nhận, phải nêu lý do hủy.');
        }
        $this->forceFill(['status' => Status::Cancelled, 'closed_by' => $user->id, 'closed_note' => $note])->save();
    }

    private function respond(Status $status, User $user, ?string $note): void
    {
        $this->assertStatus(Status::Pending);
        $this->forceFill(['status' => $status, 'responded_by' => $user->id, 'responded_at' => now(), 'response_note' => $note])->save();
    }

    private function assertStatus(Status ...$allowed): void
    {
        if (! in_array($this->status, $allowed, true)) {
            throw new DomainException("Yêu cầu đang ở trạng thái \"{$this->status->label()}\", không làm được việc này.");
        }
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'provider_id');
    }
}
