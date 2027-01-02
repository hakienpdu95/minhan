<?php

namespace Modules\ActivityLog\Models;

use App\Enums\AuditResult;
use App\Enums\PermissionEnum;
use App\Models\User;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\ActivityLog\Enums\LogLevel;
use Spatie\Activitylog\Models\Activity;

class ActivityLog extends Activity
{
    protected $table = 'activity_log';

    protected $casts = [
        'level'      => LogLevel::class,
        'result'     => AuditResult::class,
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * SRS01-FR-OPS-003 (GAP_ANALYSIS_v1.0.md §3.3 OPS-03): audit_events phải
     * append-only. Enforce ở tầng ORM (mọi write của app đi qua Eloquent) —
     * chặn UPDATE/DELETE sau khi record đã tồn tại. Không thay được việc revoke
     * UPDATE/DELETE privilege ở DB user (hạ tầng/deploy, ngoài phạm vi code).
     */
    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new \RuntimeException('activity_log là append-only — không được UPDATE record đã tồn tại (SRS01-FR-OPS-003).');
        }

        return parent::save($options);
    }

    public function delete()
    {
        throw new \RuntimeException('activity_log là append-only — không được DELETE record (SRS01-FR-OPS-003).');
    }

    // ── Relationships ─────────────────────────────────────────────

    public function onBehalfOfUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'on_behalf_of');
    }

    public function contexts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ActivityLogContext::class, 'log_id');
    }

    public function http(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ActivityLogHttp::class, 'log_id');
    }

    // ── Accessors ─────────────────────────────────────────────────

    public function getContextMapAttribute(): array
    {
        return $this->contexts
            ->mapWithKeys(fn($c) => [$c->key_name => $c->typedValue()])
            ->all();
    }

    // ── Scopes ───────────────────────────────────────────────────

    /**
     * Dòng nhật ký mà người này được đọc. Mọi trang và API đọc nhật ký phải đi qua đây. Quản trị toàn hệ thống (super-admin, người có iam.full) đọc hết;
     * khi đang đứng trong một đơn vị thì đọc dòng của đơn vị đó và dòng không gắn đơn vị. Người khác chỉ đọc dòng gắn đúng đơn vị mình: dòng không gắn đơn vị có thể kể việc của
     * đơn vị khác nên không đưa ra. Chưa thuộc đơn vị nào thì không đọc được gì.
     */
    public function scopeReadableBy(Builder $q, User $user): Builder
    {
        $unit = TenantContext::isSet() ? TenantContext::getOrganizationId() : null;
        if (self::auditsEverything($user)) {
            return $q->ofUnit($unit, withUnassigned: true);
        }

        return $user->checkPermissionTo('activitylog.view') && $unit ? $q->where('organization_id', $unit) : $q->whereRaw('0 = 1');
    }

    /** Phạm vi đã kiểm quyền xong, cho cả việc chạy nền. Không đơn vị = mọi dòng. */
    public function scopeOfUnit(Builder $q, ?string $unit, bool $withUnassigned): Builder
    {
        return $q->when($unit, fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('organization_id', $unit)->when($withUnassigned, fn (Builder $y) => $y->orWhereNull('organization_id'))));
    }

    public static function auditsEverything(User $user): bool
    {
        return $user->hasRole('super-admin') || $user->checkPermissionTo(PermissionEnum::IAM_FULL->value);
    }

    /** Có được mở nhật ký không. Chỉ để ẩn hiện, quyền thật do route chặn. */
    public static function mayRead(User $user): bool
    {
        return $user->hasRole('super-admin') || $user->checkPermissionTo('activitylog.view');
    }

    public function scopeModule(Builder $q, string $module): Builder
    {
        return $q->where('module', $module);
    }

    public function scopeAction(Builder $q, string $action): Builder
    {
        return $q->where('action', $action);
    }

    public function scopeLevel(Builder $q, int $min): Builder
    {
        return $q->where('level', '>=', $min);
    }

    public function scopeResult(Builder $q, AuditResult $result): Builder
    {
        return $q->where('result', $result->value);
    }

    /**
     * Lọc theo subject — dùng FQCN (get_class) để khớp với giá trị lưu trong DB.
     */
    public function scopeForSubject(Builder $q, Model $model): Builder
    {
        return $q->where('subject_type', get_class($model))
                 ->where('subject_id', $model->getKey());
    }
}
