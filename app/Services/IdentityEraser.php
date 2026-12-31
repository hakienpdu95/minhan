<?php

namespace App\Services;

use App\Models\Person;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/**
 * Xóa họ tên và số định danh của người đã rút toàn bộ đồng ý. Phiếu đồng ý, nhật ký, hồ sơ và số tổng hợp của kỳ đã chốt giữ nguyên.
 * Không hoàn tác được. Quy tắc: docs/phan-he-ky-bao-cao-ho-so-lao-dong-v1.md.
 */
class IdentityEraser
{
    public const PLACEHOLDER = 'Đã xóa danh tính';

    /** Người còn xuất hiện ở các bảng này thì họ tên đang dùng cho việc khác, không thuộc phạm vi phiếu đồng ý. */
    private const OTHER_USES = [
        'memberships' => ['person_id'], 'evidences' => ['person_id'], 'twin_state_nodes' => ['person_id'], 'gap_analyses' => ['person_id'], 'training_order_participants' => ['person_id'],
        'appraisal_assignments' => ['subject_person_id', 'assessor_person_id'], 'evidence_verifications' => ['verifier_person_id'],
    ];

    /** Số ngày chờ sau khi rút, hoặc null khi tính năng đang tắt. */
    public static function waitingDays(): ?int
    {
        $days = config('identity.erase_after_withdrawal_days');
        if ($days === null || $days === '') {
            return null;
        }

        return self::assertDays($days);
    }

    /** Giá trị cấu hình sai thì báo lỗi, không được hiểu thành 0 ngày rồi xóa ngay. */
    public static function assertDays(mixed $days): int
    {
        return filter_var($days, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            ?: throw new DomainException('Số ngày chờ trước khi xóa danh tính phải là số nguyên từ 1 trở lên.');
    }

    /** @return Builder<Person> người tới hạn, chưa xóa */
    public function due(int $days): Builder
    {
        // Người có nhiều dòng đã gộp chỉ được xóa khi mọi dòng đã rút hết; dòng nào chưa từng có phiếu thì không cản.
        $query = $this->withdrawn(now()->subDays($days))->whereNull('user_id')
            ->whereNotExists(fn (QueryBuilder $q) => $this->relatives($q)->where(fn (QueryBuilder $w) => $w->whereNotNull('rel.user_id')
                ->orWhereExists(fn (QueryBuilder $c) => $c->from('consents')->whereColumn('consents.person_id', 'rel.id')->where(fn (QueryBuilder $open) => $this->stillOpen($open, now()->subDays($days))))));
        foreach (self::OTHER_USES as $table => $columns) {
            foreach ($columns as $column) {
                $query->whereNotExists(fn (QueryBuilder $q) => $q->from($table)->whereColumn("{$table}.{$column}", 'persons.id'));
            }
        }

        return $query;
    }

    /** Đã rút hết và tới hạn, nhưng có tài khoản hoặc còn dữ liệu ở phần khác nên không tự xóa. */
    public function skippedCount(int $days): int
    {
        return $this->withdrawn(now()->subDays($days))->whereNotIn('id', $this->due($days)->select('id'))->count();
    }

    /** @return bool false nếu vừa có phiếu mới nên không còn thuộc diện xóa */
    public function erase(string $personId, int $days): bool
    {
        return DB::transaction(function () use ($personId, $days) {
            // Ghi nhận phiếu giấy cũng khóa dòng này, nên hai việc không chen vào nhau.
            Person::whereKey($personId)->lockForUpdate()->first();
            $person = $this->due($days)->whereKey($personId)->first();
            if ($person === null) {
                return false;
            }

            $identifiers = $person->identifiers()->delete();
            $person->update(['full_name' => self::PLACEHOLDER, 'avatar_url' => null]);
            ActivityLogger::record('privacy', 'identity.erased', $person, ['identifiers' => $identifiers, 'waiting_days' => $days]);

            return true;
        });
    }

    /** @return Builder<Person> */
    private function withdrawn(CarbonInterface $before): Builder
    {
        return Person::query()->where('full_name', '!=', self::PLACEHOLDER)
            // Phiếu ghi sau cùng của ít nhất một tổ chức đã bị rút. Phiếu bị thay bằng phiếu mới cũng có ngày rút, nhưng không phải là rút.
            ->whereHas('consents', fn (Builder $q) => $q->whereNotNull('withdrawn_at')->whereNotExists(fn (QueryBuilder $newer) => $newer->from('consents as newer')
                ->whereColumn('newer.person_id', 'consents.person_id')->whereColumn('newer.organization_id', 'consents.organization_id')->whereColumn('newer.purpose', 'consents.purpose')
                ->where(fn (QueryBuilder $w) => $w->whereColumn('newer.created_at', '>', 'consents.created_at')
                    ->orWhere(fn (QueryBuilder $same) => $same->whereColumn('newer.created_at', 'consents.created_at')->whereColumn('newer.id', '>', 'consents.id')))))
            // Còn căn cứ nào hiệu lực (kể cả theo luật), hoặc còn lần rút nào chưa đủ ngày chờ, thì chưa xóa.
            ->whereDoesntHave('consents', fn (Builder $q) => $q->where(fn (Builder $w) => $this->stillOpen($w, $before)));
    }

    private function stillOpen(Builder|QueryBuilder $query, CarbonInterface $before): void
    {
        $query->where('withdrawn_at', '>', $before)
            ->orWhere(fn ($open) => $open->whereNull('withdrawn_at')->where(fn ($e) => $e->whereNull('expires_at')->orWhere('expires_at', '>', now())));
    }

    /** Các dòng khác của cùng một người. */
    private function relatives(QueryBuilder $query): QueryBuilder
    {
        return $query->from('persons as rel')->whereColumn('rel.id', '!=', 'persons.id')
            ->whereRaw('COALESCE(rel.merged_into_person_id, rel.id) = COALESCE(persons.merged_into_person_id, persons.id)');
    }
}
