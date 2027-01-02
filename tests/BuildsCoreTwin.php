<?php

namespace Tests;

use App\Console\Commands\SeedCoreTwin;
use App\Exceptions\ConsentMissing;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\Evidence\Actions\UploadEvidenceFileAction;
use Modules\Evidence\Data\UploadEvidenceFileData;
use Modules\Evidence\Models\Evidence;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\Twin\Models\TwinStateNode;

/** Nạp lại 17 người giả lập trước mỗi test và tra kết quả theo mã P01–P17. */
trait BuildsCoreTwin
{
    use BuildsWorkers;

    /** @var list<string> tư cách thành viên của P05–P10, theo thứ tự nạp */
    private array $withoutAccount = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('sample:core-twin --remove')->assertSuccessful();
        $this->artisan('sample:core-twin')->assertSuccessful();
        $this->withoutAccount = DB::table('activity_log')->where('action', 'member.added_without_account')->orderByDesc('id')->limit(6)->pluck('subject_id')->reverse()->values()->all();
    }

    protected function unit(string $slug = SeedCoreTwin::ENTERPRISE): Organization
    {
        return Organization::where('slug', $slug)->firstOrFail();
    }

    protected function user(string $key): User
    {
        $user = User::where('email', SeedCoreTwin::email($key))->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user->fresh();
    }

    /** P05–P08 có thể là lao động mẫu dùng lại, nên tìm theo thứ tự thêm vào đơn vị thay vì theo tên. */
    protected function person(string $key): Person
    {
        if ($user = User::where('email', SeedCoreTwin::email($key))->first()) {
            return $user->person;
        }
        if ($person = PersonIdentifier::findPersonByValue(SeedCoreTwin::nationalId($key))) {
            return $person;
        }

        return Person::whereHas('memberships', fn ($q) => $q->whereKey($this->withoutAccount[array_search($key, ['P05', 'P06', 'P07', 'P08', 'P09', 'P10'], true)]))->firstOrFail();
    }

    protected function as(string $key): static
    {
        TenantContext::flush();

        return $this->actingAs($this->user($key));
    }

    /** @return array<string, string> mã Bộ chuẩn => loại khoảng cách của báo cáo mới nhất */
    protected function gaps(string $key, string $slug = SeedCoreTwin::ENTERPRISE): array
    {
        return GapAnalysis::whereIn('person_id', $this->person($key)->groupIds())->where('status', 'draft')->whereRelation('roleProfile', 'organization_id', $this->unit($slug)->id)->sole()
            ->items()->with('roleProfileCompetency.competency')->get()->mapWithKeys(fn ($i) => [substr($i->roleProfileCompetency->competency->code, 4) => $i->getRawOriginal('gap_category')])->sortKeys()->all();
    }

    protected function node(string $key, string $code, string $slug = SeedCoreTwin::ENTERPRISE): ?TwinStateNode
    {
        return TwinStateNode::whereIn('person_id', $this->person($key)->groupIds())->where('organization_id', $this->unit($slug)->id)->whereRelation('competency', 'code', "MAU-{$code}")->first();
    }

    /** @return list<array{0: ?string, 1: ?int}> điểm và cấp độ của từng bản chụp, cũ trước */
    protected function history(string $key, string $code, string $slug = SeedCoreTwin::ENTERPRISE): array
    {
        return $this->node($key, $code, $slug)?->snapshots()->with('proficiencyLevel')->orderBy('version_number')->get()->map(fn ($s) => [$s->numeric_score, $s->levelValue()])->all() ?? [];
    }

    protected function refusesConsent(string $message, callable $do): void
    {
        try {
            $do();
        } catch (ConsentMissing $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('Không bị chặn vì thiếu đồng ý.');
    }

    protected function upload(Person $owner, User $submitter, Organization $organization): Evidence
    {
        setPermissionsTeamId($organization->id);

        return TenantContext::runForOrganization($organization, fn () => app(UploadEvidenceFileAction::class)->handle($owner, new UploadEvidenceFileData('T', 'log', 'self_declared', [], organization_id: $organization->id), $submitter));
    }

    protected function assign(string $key, string $cycle, string $method = 'manager'): AppraisalAssignment
    {
        $cycle  = AppraisalCycle::withoutGlobalScopes()->where('organization_id', $this->unit()->id)->where('name', \App\Console\Commands\SeedCoreTwin::CYCLES[$cycle] ?? "Đợt mẫu {$cycle}")->firstOrFail();
        $person = $this->person($key);
        $role   = RoleProfile::where('job_position_id', $person->memberships()->where('organization_id', $this->unit()->id)->value('position_id'))->firstOrFail();

        return app(StoreAppraisalAssignmentAction::class)->handle($cycle, new StoreAppraisalAssignmentData($person->id, $method === 'self' ? $person->id : $this->user('quan-ly-1')->person->id, $role->id, $method,
            CompetencyFramework::where('code', SeedCoreTwin::FRAMEWORK)->value('id'), $cycle->end_date->format('Y-m-d')));
    }

    protected function criterion(string $code, int $level): string
    {
        return Criterion::whereHas('proficiencyLevel', fn ($q) => $q->where('level_value', $level)->whereRelation('competencyVersion.competency', 'code', "MAU-{$code}"))->firstOrFail()->id;
    }
}
