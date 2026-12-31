<?php

namespace App\Models;

use App\Support\AreaScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * Một lần dự tuyển vào một vị trí. Rào chặn dữ liệu thật đang đóng nên bảng không có cột họ tên, liên hệ hay số định danh,
 * và mã chỉ nhận dạng UV-MAU-… (CHECK candidates_synthetic_only).
 */
class Candidate extends Model
{
    use HasUuids;

    public const PREFIX = 'UV-MAU-';

    protected $fillable = ['role_profile_id', 'applied_on', 'created_by'];

    protected function casts(): array
    {
        return ['applied_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $candidate) => $candidate->code ??= self::nextCode());
    }

    /** @param ?Closure(self): void $after chạy trong cùng giao dịch với việc tạo; mỗi lần thử lại là một giao dịch mới */
    public static function register(array $attributes, ?Closure $after = null): self
    {
        return retry(3, fn () => DB::transaction(function () use ($attributes, $after) {
            $candidate = self::create($attributes);
            $after && $after($candidate);

            return $candidate;
        }), 20, fn ($e) => $e instanceof UniqueConstraintViolationException);
    }

    /** Vị trí người dùng được quản lý: super-admin xem hết, còn lại chỉ tổ chức mình. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! AreaScope::allOrganizations($user)) {
            $query->whereHas('roleProfile', fn ($q) => $q->where('organization_id', (string) $user->organization_id));
        }
    }

    /** Giữ cả hồ sơ vị trí đã xóa để kết quả cũ vẫn đọc được. */
    public function roleProfile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class)->withTrashed();
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(CandidateQualification::class)->orderBy('type')->orderByDesc('starts_on')->orderBy('id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(CandidateReview::class);
    }

    private static function nextCode(): string
    {
        $last = (int) self::selectRaw('MAX(CAST(SUBSTRING(code, ?) AS UNSIGNED)) AS n', [strlen(self::PREFIX) + 1])->value('n');

        return self::PREFIX . sprintf('%05d', $last + 1);
    }
}
