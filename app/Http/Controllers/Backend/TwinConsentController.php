<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ConsentPurpose;
use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Người đang giữ vị trí trong đơn vị đã đồng ý Bản sao số hay chưa, để ghi phiếu hoặc nhắc họ tự đồng ý. */
class TwinConsentController extends Controller
{
    use ListsRecords;

    public function __invoke(Request $request): View
    {
        $user  = $request->user();
        $all   = AreaScope::allOrganizations($user);
        $input = $request->validate(['state' => ['nullable', Rule::in(['missing', 'agreed'])], 'organization_id' => ['nullable', 'uuid']]);
        $unit  = $all ? Organization::find($input['organization_id'] ?? null) : Organization::findOrFail($user->current_organization_id ?? abort(403, 'Tài khoản chưa thuộc tổ chức nào.'));
        $state = $input['state'] ?? null;
        $wards = AreaScope::for($user)->wardCodes;
        // Cán bộ xã chỉ thấy người có hồ sơ trong xã mình.
        $scope = fn (Builder $people) => $people->when($wards !== null, fn ($q) => $q->whereHas('laborProfiles', fn ($p) => $p->whereIn('ward_code', $wards)));

        $counts = $unit ? ['all' => $scope(TwinConsent::holders($unit->id))->count(), 'missing' => $scope(TwinConsent::missingHolders($unit->id))->count()] : ['all' => 0, 'missing' => 0];
        $query  = $unit ? $scope($state === 'missing' ? TwinConsent::missingHolders($unit->id) : TwinConsent::holders($unit->id)) : Person::query()->whereRaw('0 = 1');
        $query->when($state === 'agreed', fn ($q) => $q->whereNotIn('persons.id', TwinConsent::missingHolders($unit->id)->select('persons.id')))
            ->when($this->term(), fn ($q, $term) => $q->where('full_name', 'like', $term));

        $people = $this->sorted($query, ['name' => 'full_name'])->orderBy('full_name')->orderBy('persons.id')
            ->with(['memberships' => fn ($q) => $q->where('organization_id', $unit?->id)->activeNow()->with('position:id,name'),
                'consents' => fn ($q) => $q->where('organization_id', $unit?->id)->where('purpose', ConsentPurpose::CompetencyTwin)->latest('granted_at')])
            ->paginate($this->perPage())->withQueryString();

        return view('backend.twin-consents.index', [
            'unit'          => $unit,
            'organizations' => $all ? Organization::orderBy('name')->get(['id', 'name']) : null,
            'state'         => $state,
            'counts'        => $counts + ['agreed' => $counts['all'] - $counts['missing']],
            'people'        => $people,
            'agreed'        => $unit ? TwinConsent::peopleIn($unit->id, $people->modelKeys()) : [],
        ]);
    }
}
