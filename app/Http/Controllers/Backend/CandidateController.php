<?php

namespace App\Http\Controllers\Backend;

use App\Enums\RequirementOutcome as Outcome;
use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Candidate;
use App\Models\ForeignLanguageCertificate;
use App\Services\CandidateMatcher;
use App\Support\AreaScope;
use App\Support\CandidateStanding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\RoleProfile\Enums\RequirementType;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Support\QualificationRules;

/** Ứng viên giả lập của từng vị trí và kết quả đối chiếu điều kiện đầu vào. Không nhận họ tên hay thông tin liên hệ. */
class CandidateController extends Controller
{
    use ListsRecords;

    public function index(Request $request, CandidateMatcher $matcher): View
    {
        $filter   = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $profiles = $this->profiles($request)->with(['jobPosition:id,name,code', 'organization:id,name'])->withCount(['requirements as confirmed_count' => fn ($q) => $q->confirmed()])
            ->where(fn ($q) => $q->where('status', RoleProfileStatus::Active)->orWhereIn('id', Candidate::select('role_profile_id'))->orWhere('status', RoleProfileStatus::Draft))->get()->sortBy(fn (RoleProfile $p) => $p->positionName())->values();
        $profile  = $profiles->firstWhere('id', $filter('profile'));

        // Kết luận tính lúc mở trang nên phải đối chiếu hết mới đếm và lọc được theo nhóm.
        $all = Candidate::visibleTo($request->user())->when($filter('profile') !== '', fn ($q) => $q->where('role_profile_id', $filter('profile')))
            ->with([...CandidateMatcher::RELATIONS, 'roleProfile.jobPosition' => fn ($q) => $q->withTrashed(), 'roleProfile.organization:id,name'])->orderByDesc('applied_on')->orderByDesc('code')->get()
            ->map(fn (Candidate $candidate) => new CandidateStanding($candidate, $matcher->compare($candidate)));

        $search = Str::lower(Str::ascii($filter('q')));
        $found  = $search === '' ? $all : $all->filter(fn (CandidateStanding $s) => str_contains(Str::lower(Str::ascii("{$s->candidate->code} {$s->candidate->roleProfile->positionName()}")), $search));
        $group  = array_key_exists($filter('group'), CandidateStanding::GROUPS) ? $filter('group') : null;
        $sort   = [
            'code'    => fn (CandidateStanding $s) => $s->candidate->code,
            'applied' => fn (CandidateStanding $s) => $s->candidate->applied_on->toDateString(),
        ][$filter('sort')] ?? null;
        $shown  = ($group ? $found->where('group', $group) : $found)->pipe(fn ($rows) => $sort
            ? $rows->sortBy($sort, SORT_REGULAR, $filter('dir') === 'desc') : $rows->sortBy(fn (CandidateStanding $s) => array_search($s->group, array_keys(CandidateStanding::GROUPS), true)));
        $size   = $this->perPage();
        $page   = max(1, $request->integer('page', 1));

        return view('backend.candidates.index', [
            'candidates' => new LengthAwarePaginator($shown->forPage($page, $size)->values(), $shown->count(), $size, $page, ['path' => $request->url(), 'query' => $request->except('page')]),
            'counts'     => $found->countBy('group'),
            'group'      => $group,
            'profiles'   => $profiles->whereIn('id', Candidate::visibleTo($request->user())->distinct()->pluck('role_profile_id')),
            'profile'    => $profile,
            'needs'      => $profile ? $this->needs($all) : collect(),
            'selectable' => $profiles->where('status', RoleProfileStatus::Active),
            'drafts'     => $profiles->where('status', RoleProfileStatus::Draft),
            'allUnits'   => AreaScope::allOrganizations($request->user()),
        ]);
    }

    /** Từng điều kiện của một vị trí và bao nhiêu ứng viên đạt, để thấy điều kiện nào đang vướng nhiều. @param  Collection<int, CandidateStanding>  $standings */
    private function needs(Collection $standings): Collection
    {
        return $standings->flatMap(fn (CandidateStanding $s) => $s->conditions)->groupBy('requirement.id')->map(fn (Collection $same) => [
            'requirement' => $same[0]['requirement'],
            'alternatives' => collect($same[0]['rows'])->skip(1)->pluck('requirement'),
            'total' => $same->count(), 'counts' => $same->countBy(fn (array $c) => $c['outcome']->value),
        ])->values();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'role_profile_id' => ['required', 'uuid'],
            'applied_on'      => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:2000-01-01'],
        ], ['role_profile_id.*' => 'Chọn vị trí dự tuyển.', 'applied_on.*' => 'Ngày dự tuyển không được sau hôm nay.']);
        $profile   = $this->profiles($request)->where('status', RoleProfileStatus::Active)->findOrFail($data['role_profile_id']);
        $candidate = Candidate::register(['role_profile_id' => $profile->id, 'applied_on' => $data['applied_on'], 'created_by' => $request->user()->id],
            fn (Candidate $new) => ActivityLogger::record('candidate', 'created', $new));

        return redirect()->route('backend.candidates.show', $candidate)->with('success', "Đã tạo {$candidate->code}. Hãy khai bằng cấp, chứng chỉ và kinh nghiệm.");
    }

    public function show(Request $request, string $candidate, CandidateMatcher $matcher): View
    {
        $found  = $this->find($request, $candidate)->load([...CandidateMatcher::RELATIONS, 'roleProfile.jobPosition' => fn ($q) => $q->withTrashed(), 'roleProfile.organization:id,name']);

        return view('backend.candidates.show', [
            'candidate'    => $found,
            'standing'     => new CandidateStanding($found, $matcher->compare($found, withFingerprints: true)),
            'certificates' => ForeignLanguageCertificate::where('is_active', true)->orderBy('language')->orderBy('certificate_name')->get(),
            'jobs'         => JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function destroy(Request $request, string $candidate): RedirectResponse
    {
        $found = $this->find($request, $candidate);
        DB::transaction(function () use ($found) {
            $found->delete();
            ActivityLogger::record('candidate', 'deleted', $found, ['code' => $found->code]);
        });

        return redirect()->route('backend.candidates.index')->with('success', "Đã xóa {$found->code}.");
    }

    public function storeQualification(Request $request, string $candidate): RedirectResponse
    {
        $found = $this->find($request, $candidate);
        $data  = $request->validate([
            ...QualificationRules::rules(RequirementType::declarable()),
            'starts_on' => ['nullable', 'required_if:type,experience', 'date_format:Y-m-d', 'before_or_equal:' . $found->applied_on->toDateString(), 'after:1950-01-01'],
            'ends_on'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:2100-01-01'],
        ], [...QualificationRules::messages(), 'starts_on.required_if' => 'Nhập ngày bắt đầu làm.', 'starts_on.*' => 'Ngày cấp hoặc ngày bắt đầu không được sau ngày dự tuyển.', 'ends_on.*' => 'Ngày hết hạn hoặc ngày thôi làm phải sau ngày bắt đầu.']);

        DB::transaction(function () use ($found, $data) {
            $found->qualifications()->create([
                ...array_diff_key(QualificationRules::only($data), ['min_months' => 1]), 'type' => $data['type'], 'starts_on' => $data['starts_on'] ?? null,
                'ends_on' => $data['type'] === RequirementType::Education->value ? null : $data['ends_on'] ?? null,
            ]);
            ActivityLogger::record('candidate', 'qualification.created', $found, ['type' => $data['type']]);
        });

        return $this->back($found, 'Đã thêm thông tin khai.');
    }

    public function destroyQualification(Request $request, string $candidate, string $qualification): RedirectResponse
    {
        $found = $this->find($request, $candidate);
        $item  = $found->qualifications()->findOrFail($qualification);
        DB::transaction(function () use ($found, $item) {
            $item->delete();
            ActivityLogger::record('candidate', 'qualification.deleted', $found, ['type' => $item->type->value]);
        });

        return $this->back($found, 'Đã xóa thông tin khai.');
    }

    /** Người xem kết luận một điều kiện; gửi outcome rỗng là bỏ kết luận, quay về kết quả đối chiếu. */
    public function review(Request $request, string $candidate, string $requirement, CandidateMatcher $matcher): RedirectResponse
    {
        $data = $request->validate([
            'outcome'     => ['nullable', Rule::in([Outcome::Met->value, Outcome::Missing->value])],
            'note'        => ['nullable', 'required_with:outcome', 'string', 'max:500'],
            'fingerprint' => ['required', 'string', 'size:40'],
        ], ['note.*' => 'Ghi lý do, tối đa 500 ký tự.']);

        return DB::transaction(function () use ($request, $candidate, $requirement, $matcher, $data) {
            $found = $this->find($request, $candidate, lock: true)->load(CandidateMatcher::RELATIONS);
            $item  = $found->roleProfile->requirements->whereNotNull('confirmed_at')->firstWhere('id', $requirement) ?? abort(404);
            $row   = $matcher->row($found, $item);
            if ($row['fingerprint'] !== $data['fingerprint']) {
                return $this->back($found)->withErrors('Thông tin khai hoặc điều kiện vừa thay đổi, hãy xem lại rồi kết luận.');
            }
            if (empty($data['outcome'])) {
                $found->reviews()->where('requirement_id', $item->id)->delete();
            } else {
                $found->reviews()->updateOrCreate(['requirement_id' => $item->id], [
                    'outcome' => $data['outcome'], 'note' => $data['note'], 'fingerprint' => $row['fingerprint'], 'reviewed_by' => $request->user()->id,
                ]);
            }
            ActivityLogger::record('candidate', 'requirement.reviewed', $found, ['requirement_id' => $item->id, 'automatic' => $row['automatic']->value, 'outcome' => $data['outcome'] ?? null, 'note' => $data['note'] ?? null]);

            return $this->back($found, 'Đã ghi kết luận.');
        });
    }

    private function find(Request $request, string $id, bool $lock = false): Candidate
    {
        return Candidate::visibleTo($request->user())->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    /** Vị trí nhận ứng viên được: trong phạm vi quản lý và đã có điều kiện xác nhận. */
    private function profiles(Request $request): Builder
    {
        return RoleProfile::query()->whereHas('requirements', fn ($q) => $q->confirmed())->whereHas('jobPosition')
            ->when(! AreaScope::allOrganizations($request->user()), fn ($q) => $q->where('organization_id', (string) $request->user()->organization_id));
    }

    private function back(Candidate $candidate, ?string $message = null): RedirectResponse
    {
        return redirect()->route('backend.candidates.show', $candidate)->with($message ? ['success' => $message] : []);
    }
}
