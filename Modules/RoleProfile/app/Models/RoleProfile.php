<?php

namespace Modules\RoleProfile\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Collection;
use Closure;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Support\ProfileContent;

class RoleProfile extends Model
{
    use HasUuids;

    use SoftDeletes;

    /** Các mục của bản mô tả công việc, ngoài mục tiêu, nhiệm vụ và năng lực đã có chỗ riêng. */
    public const SECTIONS = [
        'rank'               => 'Ngạch tương ứng',
        'location'           => 'Địa điểm làm việc',
        'process'            => 'Quy trình công việc liên quan',
        'internal_relations' => 'Quan hệ bên trong',
        'external_relations' => 'Quan hệ bên ngoài',
        'authority'          => 'Phạm vi quyền hạn',
        'working_conditions' => 'Điều kiện làm việc',
        'education'          => 'Trình độ đào tạo',
        'training'           => 'Bồi dưỡng, chứng chỉ',
        'experience'         => 'Kinh nghiệm, thành tích công tác',
        'qualities'          => 'Phẩm chất cá nhân',
        'other_requirements' => 'Các yêu cầu khác',
    ];

    protected $table = 'role_profiles';

    protected $fillable = [
        'organization_id',
        'job_position_id',
        'framework_code',
        'version_no',
        'source_profile_id',
        'change_reason',
        'created_by',
        'status',
        'effective_from',
        'effective_to',
        'responsibility_scope',
        'job_description',
        'source_reference',
    ];

    protected function casts(): array
    {
        return [
            'status'              => RoleProfileStatus::class,
            'version_no'          => 'integer',
            'effective_from'      => 'datetime',
            'effective_to'        => 'datetime',
            'job_description'     => 'array',
            'published_snapshot'  => 'json:unicode',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $profile) {
            // Bản đã xóa vẫn giữ số của nó.
            $profile->version_no ??= (int) self::withTrashed()->where($profile->only(['job_position_id', 'organization_id']))->max('version_no') + 1;
            $profile->created_by ??= auth()->id();
        });
    }

    /** Chụp nội dung ngay trước khi lưu trạng thái ban hành. Các cột này không nằm trong fillable, và CSDL có trigger không cho sửa lại. */
    public function takeSnapshot(): void
    {
        $content = ProfileContent::live($this);
        $this->forceFill(['position_code_snapshot' => $content['position']['code'], 'position_name_snapshot' => $content['position']['name'],
            'published_snapshot' => $content + ['issued_by' => auth()->user()?->only(['id', 'name']), 'issued_at' => now()->toDateTimeString()]]);
    }

    /** Tên vị trí của phiên bản này: bản đã ban hành giữ tên lúc ban hành. */
    public function positionName(): string
    {
        return $this->position_name_snapshot ?? $this->jobPosition?->name ?? '—';
    }

    /** v1, v2… chỉ để hiển thị; sắp xếp và tính toán dùng version_no. */
    protected function version(): Attribute
    {
        return Attribute::get(fn () => "v{$this->version_no}");
    }

    /**
     * Khóa vị trí rồi khóa mọi phiên bản của nó trong tổ chức này, để hai người cùng tạo hoặc cùng ban hành thì phải lần lượt.
     *
     * @template T
     * @param Closure(Collection<int, self>): T $change
     * @return T
     */
    public static function withVersions(string $positionId, string $organizationId, Closure $change): mixed
    {
        try {
            return DB::transaction(function () use ($positionId, $organizationId, $change) {
                JobPosition::withTrashed()->whereKey($positionId)->lockForUpdate()->value('id');

                return $change(self::where(['job_position_id' => $positionId, 'organization_id' => $organizationId])->orderByDesc('version_no')->lockForUpdate()->get());
            });
        } catch (UniqueConstraintViolationException $e) {
            // Khóa ở trên đã ngăn; chỉ tới đây khi có chỗ ghi không đi qua khóa.
            report($e);
            throw ValidationException::withMessages(['status' => 'Vị trí này vừa có phiên bản khác được tạo hoặc ban hành. Tải lại trang rồi thử lại.']);
        }
    }

    /**
     * Bản mà phiên bản kế tiếp phải dựa vào: bản đang hiệu lực, không có thì bản đã thu hồi có số lớn nhất.
     *
     * @param Collection<int, self> $versions
     */
    public static function issued(Collection $versions): ?self
    {
        return $versions->firstWhere('status', RoleProfileStatus::Active) ?? $versions->where('status', RoleProfileStatus::Retired)->sortByDesc('version_no')->first();
    }

    /** Dùng được cho nghiệp vụ mới. Dữ liệu cũ trỏ tới bản đã thu hồi vẫn giữ nguyên, tra theo id. */
    public function scopeNotRetired(Builder $query): void
    {
        $query->where('status', '!=', RoleProfileStatus::Retired);
    }

    public const LOCKED = 'Chỉ sửa được bản nháp. Hãy tạo phiên bản mới.';

    public const UNDELETABLE = 'Chỉ xóa được bản nháp. Bản đã ban hành phải giữ để tra cứu; không dùng nữa thì thu hồi.';

    public function isDraft(): bool
    {
        return $this->status === RoleProfileStatus::Draft;
    }

    /**
     * Mọi thay đổi nội dung đi qua đây: chỉ bản nháp mới sửa được, vì bản đã ban hành là căn cứ của đánh giá và ứng viên đang trỏ tới.
     * Khóa hồ sơ trong giao dịch để không ai ban hành giữa chừng.
     *
     * @template T
     * @param Closure(self): T $change
     * @return T
     */
    public static function whileDraft(string $id, Closure $change, string $refusal = self::LOCKED): mixed
    {
        return DB::transaction(function () use ($id, $change, $refusal) {
            $profile = self::whereKey($id)->lockForUpdate()->firstOrFail();

            return $profile->isDraft() ? $change($profile) : throw ValidationException::withMessages(['status' => $refusal]);
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_profile_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function tasks(): HasMany
    {
        // Nhiệm vụ thêm tay sau này không có số thứ tự, xếp cuối.
        return $this->hasMany(RoleProfileTask::class)->orderByRaw('order_column IS NULL')->orderBy('order_column')->orderBy('id');
    }

    public function issues(): HasMany
    {
        return $this->hasMany(RoleProfileIssue::class)->orderBy('order_column');
    }

    public function requirements(): HasMany
    {
        return $this->hasMany(RoleProfileRequirement::class)->orderBy('order_column')->orderBy('id');
    }

    public function competencies(): HasMany
    {
        return $this->hasMany(RoleProfileCompetency::class);
    }
}
