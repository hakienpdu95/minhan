<?php

namespace Modules\GapAnalysis\Services;

use App\Models\Membership;
use App\Models\Person;
use App\Models\User;
use App\Support\TwinConsent;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\GapAnalysis\Actions\RunGapAnalysisAction;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Models\GapSummaryItem;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

/** Lập, chốt, bỏ bản tổng hợp khoảng cách. Luôn chạy lại phân tích cho mọi người rồi mới đếm, nên không dùng nhầm kết quả cũ. */
class GapSummaryBuilder
{
    /** Nhiều đơn vị lập cùng lúc mà CSDL báo khóa chéo thì chạy lại. */
    private const ATTEMPTS = 3;

    public function draft(string $organizationId, string $positionId, User $actor): GapSummary
    {
        return DB::transaction(function () use ($organizationId, $positionId, $actor) {
            $this->lock($positionId);
            if (GapSummary::chain($organizationId, $positionId)->where('status', GapSummary::DRAFT)->exists()) {
                throw new DomainException('Vị trí này đang có một bản nháp. Hãy chốt hoặc xóa bản đó trước.');
            }
            $profile   = RoleProfile::where(['organization_id' => $organizationId, 'job_position_id' => $positionId, 'status' => RoleProfileStatus::Active])->first()
                ?? throw new DomainException('Vị trí này chưa có hồ sơ vị trí đang hiệu lực trong đơn vị.');
            $framework = CompetencyFramework::usableBy($organizationId)->where('code', $profile->framework_code)->where('status', CompetencyFrameworkStatus::Active)->first()
                ?? throw new DomainException('Khung năng lực của hồ sơ vị trí chưa có phiên bản đang hiệu lực.');
            $summary = GapSummary::create([
                'organization_id' => $organizationId, 'job_position_id' => $positionId, 'role_profile_id' => $profile->id, 'framework_version_id' => $framework->id,
                'version_no' => 1 + (int) GapSummary::chain($organizationId, $positionId)->max('version_no'), 'created_by' => $actor->id,
            ]);
            $this->count($summary);
            $this->log('created', $summary, $actor);

            return $summary;
        }, self::ATTEMPTS);
    }

    /** Đếm lại tại thời điểm chốt rồi khóa. */
    public function finalize(GapSummary $summary, User $actor): void
    {
        DB::transaction(function () use ($summary, $actor) {
            $this->lock($summary->job_position_id);
            $fresh = $this->fresh($summary);
            if (RoleProfile::whereKey($fresh->role_profile_id)->value('status') !== RoleProfileStatus::Active) {
                throw new DomainException('Hồ sơ vị trí đã có phiên bản khác từ lúc lập bản này. Hãy xóa bản nháp và lập lại.');
            }
            if ($fresh->framework->status !== CompetencyFrameworkStatus::Active) {
                throw new DomainException('Khung năng lực đã có phiên bản khác từ lúc lập bản này. Hãy xóa bản nháp và lập lại.');
            }
            $this->count($fresh);
            $fresh->forceFill(['status' => GapSummary::FINALIZED, 'finalized_by' => $actor->id, 'finalized_at' => now()])->save();
            $this->log('finalized', $fresh, $actor);
        }, self::ATTEMPTS);
        $summary->refresh();
    }

    public function delete(GapSummary $summary, User $actor): void
    {
        DB::transaction(function () use ($summary, $actor) {
            $this->lock($summary->job_position_id);
            $fresh = $this->fresh($summary);
            $fresh->delete();
            $this->log('deleted', $fresh, $actor);
        });
    }

    /** Khóa dùng chung với việc đặt đơn, để hạn mức không bị tính trên hai bản khác nhau cùng lúc. */
    public static function lock(string $positionId): void
    {
        JobPosition::withTrashed()->whereKey($positionId)->lockForUpdate()->firstOrFail();
    }

    private function fresh(GapSummary $summary): GapSummary
    {
        $fresh = GapSummary::whereKey($summary->id)->lockForUpdate()->firstOrFail();
        if ($fresh->isFinalized()) {
            throw new DomainException('Bản tổng hợp đã chốt, không sửa hay xóa được. Hãy lập bản thay thế.');
        }

        return $fresh;
    }

    private function count(GapSummary $summary): void
    {
        $profile = $summary->roleProfile;
        $needed  = $profile->competencies()->where('is_mandatory', true)->whereNotNull('competency_id')->with('competency')->get();
        $known   = $summary->framework->competencyVersions()->whereIn('competency_id', $needed->pluck('competency_id'))->pluck('competency_id');
        if ($needed->isEmpty() || $needed->pluck('competency_id')->diff($known)->isNotEmpty()) {
            throw new DomainException('Hồ sơ vị trí chưa có năng lực bắt buộc, hoặc có năng lực nằm ngoài khung đang hiệu lực.');
        }
        $people = $this->people($summary);
        if ($people->isEmpty()) {
            throw new DomainException('Chưa có ai giữ vị trí này mà đã đồng ý cho dùng Bản sao số.');
        }

        $empty = ['columns' => array_fill_keys(array_values(GapSummaryItem::COLUMNS), 0), 'levels' => array_fill_keys([0, ...array_map(fn ($level) => $level->value, ProficiencyScale::cases())], 0)];
        $tally = $needed->mapWithKeys(fn ($row) => [$row->id => $empty])->all();
        [$assessed, $meeting] = [0, 0];
        $needs = RunGapAnalysisAction::needs($profile);
        foreach ($people as $person) {
            $seen = [];
            foreach (app(RunGapAnalysisAction::class)->handle($person, $profile, $needs)->items()->with('currentSnapshot.proficiencyLevel')->get() as $item) {
                $column = GapSummaryItem::COLUMNS[$item->gap_category->value];
                $tally[$item->role_profile_competency_id]['columns'][$column]++;
                $seen[] = $column;
                if (! in_array($column, ['insufficient_data', 'needs_reverification'], true)) {
                    $tally[$item->role_profile_competency_id]['levels'][$item->currentSnapshot->levelValue()]++;
                }
            }
            // HPI14: chỉ xét người có kết quả dùng được ở mọi năng lực bắt buộc.
            if (array_intersect($seen, ['insufficient_data', 'needs_reverification']) === []) {
                $assessed++;
                $meeting += in_array('below_min', $seen, true) ? 0 : 1;
            }
        }

        $summary->items()->get()->each->delete();
        foreach ($needed as $row) {
            $item = $summary->items()->create([
                'competency_id' => $row->competency_id, 'competency_label' => "{$row->competency->code} – {$row->competency->name}", 'min_level' => $row->min_level, 'target_level' => $row->target_level,
                'people_count' => $people->count(), ...$tally[$row->id]['columns'],
            ]);
            foreach ($tally[$row->id]['levels'] as $level => $count) {
                $item->levels()->create(['level_value' => $level, 'people_count' => $count]);
            }
        }
        $summary->update(['people_count' => $people->count(), 'people_assessed' => $assessed, 'people_meeting_min' => $meeting]);
    }

    /** Người đang giữ vị trí ở đơn vị, mỗi người một lần, đã đồng ý cho đơn vị này. @return Collection<int, Person> */
    private function people(GapSummary $summary): Collection
    {
        return Membership::where('organization_id', $summary->organization_id)->where('position_id', $summary->job_position_id)->activeNow()->with('person')->get()
            ->map(fn (Membership $membership) => $membership->person->canonical())->unique('id')
            ->filter(fn (Person $person) => TwinConsent::allows($person->id, $summary->organization_id))->values();
    }

    /** Nhật ký chỉ ghi phiên bản và vị trí, không ghi số người. */
    private function log(string $action, GapSummary $summary, User $actor): void
    {
        ActivityLogger::record('gap_analysis', "gap_summary.{$action}", $summary, ['actor_id' => $actor->id, 'organization_id' => $summary->organization_id, 'job_position_id' => $summary->job_position_id, 'version' => $summary->version_no]);
    }
}
