<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ConsentPurpose;
use App\Enums\PermissionEnum as P;
use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use App\Support\TwinConsent;
use App\Support\UnitPeople;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\Organization\Services\MembershipSyncService;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Models\JobPosition;

/** Mọi người của đơn vị, kể cả người không có tài khoản: đang giữ vị trí nào, còn thiếu gì để được đánh giá; gán vị trí cho nhiều người một lần. */
class PeopleController extends Controller
{
    use ListsRecords;

    private const REMOVE = 'none';

    public function index(Request $request): View
    {
        $user  = $request->user();
        $all   = AreaScope::allOrganizations($user);
        $state = $request->validate(['state' => ['nullable', Rule::in(array_keys(UnitPeople::LABELS))]])['state'] ?? null;
        $unit  = $this->unit($request);
        $scope = fn (Builder $people) => $this->inMyWards($people, $user);
        $query = $unit ? $scope(UnitPeople::query($unit->id, $state)) : Person::query()->whereRaw('0 = 1');
        $query->when($this->term(), fn ($q, $term) => $q->where('full_name', 'like', $term));

        $people = $this->sorted($query, ['name' => 'full_name'])->orderBy('full_name')->orderBy('persons.id')
            ->with(['memberships' => fn ($q) => $q->where('organization_id', $unit?->id)->activeNow()->with('position:id,name'),
                'consents' => fn ($q) => $q->where('organization_id', $unit?->id)->where('purpose', ConsentPurpose::CompetencyTwin)->latest('granted_at')])
            ->paginate($this->perPage())->withQueryString();

        return view('backend.people.index', [
            'unit'          => $unit,
            'organizations' => $all ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'state'         => $state,
            'counts'        => $unit ? collect([null, UnitPeople::NO_POSITION, UnitPeople::NO_CONSENT, UnitPeople::NO_EVIDENCE])->mapWithKeys(fn ($key) => [$key ?? 'all' => $scope(UnitPeople::query($unit->id, $key))->count()]) : collect(),
            'people'        => $people,
            'agreed'        => $unit ? TwinConsent::peopleIn($unit->id, $people->modelKeys()) : [],
            'positions'     => $unit && $this->mayAssign($user) ? $this->positions($unit->id) : null,
            'maySubmitFor'  => $unit && ! $all && EvidenceSubmissionPolicy::staffMaySubmit($user),
        ]);
    }

    public function assign(Request $request, MembershipSyncService $memberships): RedirectResponse
    {
        abort_unless($this->mayAssign($request->user()), 403, 'Bạn không được gán vị trí cho người trong đơn vị.');
        $data = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['uuid', 'distinct'], 'position_id' => ['required', 'string', 'max:36']],
            ['ids.*' => 'Chọn ít nhất một người trong danh sách.', 'position_id.*' => 'Chọn vị trí.']);
        $unit     = $this->unit($request) ?? abort(404);
        $position = $data['position_id'] === self::REMOVE ? null : ($this->positions($unit->id)->firstWhere('id', $data['position_id']) ?? null);
        if ($position === null && $data['position_id'] !== self::REMOVE) {
            return back()->withErrors('Vị trí này không dùng được ở đơn vị. Chọn vị trí đang hoạt động trong danh sách.');
        }
        // Người ngoài đơn vị hoặc ngoài xã phụ trách thì từ chối cả lần gán, không lặng lẽ bỏ qua.
        $found = $this->inMyWards(UnitPeople::query($unit->id), $request->user())->whereKey($data['ids'])->pluck('persons.id');
        if ($found->count() !== count($data['ids'])) {
            return back()->withErrors('Có người không còn thuộc đơn vị. Tải lại danh sách rồi chọn lại.');
        }

        try {
            $changed = $memberships->assignPosition($found->all(), $unit, $position?->id, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }
        $open = $this->openForms($found, $unit->id, $position?->id);

        return back()->with('success', ($changed === 0 ? 'Không có gì thay đổi, những người này đã ở đúng vị trí.' : ($position ? "Đã gán {$changed} người vào vị trí {$position->name}." : "Đã bỏ vị trí của {$changed} người."))
            . ($open ? " Còn {$open} phiếu đang chấm theo vị trí cũ: chốt nốt, hoặc hủy rồi giao lại theo vị trí mới." : ''));
    }

    /** Phiếu chưa chốt giữ nguyên yêu cầu của vị trí lúc giao, nên phải nhắc người quản lý. */
    private function openForms(Collection $people, string $unit, ?string $positionId): int
    {
        return AppraisalForm::whereIn('status', [AppraisalFormStatus::Draft, AppraisalFormStatus::Submitted])
            ->whereHas('assignment', fn ($q) => $q->whereIn('subject_person_id', $people)->whereHas('cycle', fn ($c) => $c->where('organization_id', $unit))
                ->whereHas('roleProfile', fn ($r) => $r->when($positionId, fn ($w, $id) => $w->where('job_position_id', '!=', $id))))->count();
    }

    private function mayAssign(User $user): bool
    {
        return AreaScope::allOrganizations($user) || $user->checkPermissionTo(P::USERS_MANAGE->value);
    }

    /** @return Collection<int, JobPosition> */
    private function positions(string $unit): Collection
    {
        return JobPosition::where('status', JobPositionStatus::Active)->assignable()->where(fn ($q) => $q->where('organization_id', $unit)->orWhereNull('organization_id'))->orderBy('name')->get(['id', 'name'])->toBase();
    }

    /** Cán bộ xã chỉ thấy người có hồ sơ trong xã mình. */
    private function inMyWards(Builder $people, User $user): Builder
    {
        $wards = AreaScope::for($user)->wardCodes;

        return $people->when($wards !== null, fn ($q) => $q->whereHas('laborProfiles', fn ($p) => $p->whereIn('ward_code', $wards)));
    }

    /** Người không phải super-admin luôn là đơn vị của mình, không lấy giá trị gửi lên. */
    private function unit(Request $request): ?Organization
    {
        if (AreaScope::allOrganizations($request->user())) {
            return Organization::find($request->validate(['organization_id' => ['nullable', 'uuid']])['organization_id'] ?? null);
        }

        return Organization::findOrFail($request->user()->current_organization_id ?? abort(403, 'Tài khoản chưa thuộc tổ chức nào.'));
    }
}
