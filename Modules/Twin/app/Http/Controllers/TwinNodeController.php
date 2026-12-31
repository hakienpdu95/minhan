<?php

namespace Modules\Twin\Http\Controllers;

use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use App\Support\TwinConsent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\Evidence\Support\SubmissionGuide;
use Modules\Twin\Actions\VerifySnapshotHashAction;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Queries\GetTwinNodeTimelineHandler;
use Modules\Twin\Queries\GetTwinNodeTimelineQuery;
use Modules\Twin\Support\TwinOverview;

class TwinNodeController extends Controller
{
    use ListsRecords;

    public function myTwin(Request $request)
    {
        $this->authorize('viewSelf', TwinStateNode::class);

        $mine     = fn () => TwinStateNode::query()->whereIn('twin_state_nodes.person_id', Person::groupOf($request->user()->person?->id));
        $official = $mine()->official()->pluck('id');

        return view('twin::nodes.my', [
            'units' => TwinOverview::people($mine()->official()),
            // Hai dòng hồ sơ đã gộp cùng có một năng lực: chuỗi của dòng phụ không còn là kết quả chính thức nhưng không được mất.
            'old'   => $mine()->whereNotIn('id', $official)->with(['competency', 'organization', 'currentSnapshot.proficiencyLevel'])->get(),
        ]);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', TwinStateNode::class);

        $filter = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $cycle  = $filter('cycle') !== '' ? AppraisalCycle::findOrFail($filter('cycle')) : null;
        $cycle && $this->authorize('view', $cycle);

        $canViewAll = AreaScope::allOrganizations($request->user()) && $request->user()->can('twin.manage'); // can(): super-admin phải nêu lý do trước
        // Chuỗi rỗng = không khớp gì: null nghĩa là không giới hạn.
        $organizationId = $canViewAll ? ($cycle?->organization_id ?? ($filter('organization_id') ?: null)) : (string) $request->user()->organization_id;

        $people = TwinOverview::people($this->visibleIn($organizationId)
            ->when($cycle, fn ($q) => $q->whereIn('twin_state_nodes.person_id', $cycle->personIds())));

        $search = Str::lower(Str::ascii($filter('q')));
        $people = $people->when($search !== '', fn ($all) => $all->filter(fn (object $p) => str_contains(Str::lower(Str::ascii("{$p->name} {$p->position}")), $search)));
        $counts = $people->countBy('group');
        $group  = array_key_exists($filter('group'), TwinOverview::GROUPS) ? $filter('group') : null;
        $shown  = $group ? $people->where('group', $group) : $people;
        // Chưa chọn cột sắp xếp thì người cần chú ý đứng trước.
        $sort   = [
            'name'    => fn (object $p) => $p->name,
            'met'     => fn (object $p) => $p->required ? $p->met / $p->required : -1,
            'updated' => fn (object $p) => (string) $p->updatedAt,
        ][$filter('sort')] ?? null;
        $shown  = $sort ? $shown->sortBy($sort, SORT_REGULAR, $filter('dir') === 'desc') : $shown;
        $size   = $this->perPage();
        $page   = max(1, $request->integer('page', 1));

        return view('twin::nodes.index', [
            'people'        => new LengthAwarePaginator($shown->forPage($page, $size)->values(), $shown->count(), $size, $page, ['path' => $request->url(), 'query' => $request->except('page')]),
            'counts'        => $counts,
            'group'         => $group,
            'cycle'         => $cycle,
            'canViewAll'    => $canViewAll,
            'organizations' => $canViewAll && ! $cycle ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /** Kết quả chính thức, còn đồng ý, của người đang thuộc đơn vị; null là mọi đơn vị. */
    private function visibleIn(?string $organizationId): Builder
    {
        return TwinStateNode::query()->official()->consented()
            ->when($organizationId !== null, fn ($q) => $q->where('twin_state_nodes.organization_id', $organizationId)->whereHas('person', fn ($p) => $p->activeIn($organizationId)));
    }

    /** Một năng lực của một người, đặt cạnh các năng lực khác của người đó. */
    public function show(Request $request, TwinStateNode $node, GetTwinNodeTimelineHandler $timeline)
    {
        $this->authorize('view', $node);
        TwinConsent::assertReadable($request->user(), $node->person_id, $node->organization_id);

        $node->load(['person.mergedInto', 'organization', 'competency', 'currentSnapshot.proficiencyLevel']);
        $isSubject = (bool) $request->user()->person?->owns($node->person_id);
        $group     = Person::groupOf($node->person_id)->pluck('id');
        $person    = TwinOverview::people(TwinStateNode::query()->official()->when(! $isSubject, fn ($q) => $q->consented())
            ->where('twin_state_nodes.organization_id', $node->organization_id)->whereIn('twin_state_nodes.person_id', $group))->first();

        $user      = $request->user();
        // Nộp thay chỉ được ở đúng đơn vị đang làm việc và khi đơn vị cho phép.
        $maySubmit = $isSubject ? $user->can('create', Evidence::class) : EvidenceSubmissionPolicy::allows($user, $node->person->canonical(), $node->organization_id);
        $guide     = collect(SubmissionGuide::for($group, [$node->organization_id])['profiles'])->flatMap(fn (array $p) => $p['competencies'])->flatMap(fn (array $c) => $c['criteria']);

        return view('twin::nodes.show', [
            'colleagues'    => ! $isSubject && $user->can('viewAny', TwinStateNode::class) ? TwinOverview::people($this->visibleIn($node->organization_id)) : collect(),
            'maySubmit'     => $maySubmit,
            'suggestions'   => $guide->pluck('suggestions', 'id'),
            'node'          => $node,
            'person'        => $person,
            // Không có trong danh sách chính thức: đây là chuỗi của dòng hồ sơ đã gộp.
            'item'          => $person?->items->firstWhere('nodeId', $node->id),
            'snapshots'     => $timeline->handle(new GetTwinNodeTimelineQuery($node)),
            'levels'        => $node->currentSnapshot?->competencyLevels() ?? collect(),
            'isSubject'     => $isSubject,
            'canVerifyHash' => $request->user()->can('system.config'),
        ]);
    }

    public function verifyHash(TwinStateNode $node, TwinSnapshot $snapshot, VerifySnapshotHashAction $action)
    {
        $this->authorize('view', $node);
        TwinConsent::assertReadable(request()->user(), $node->person_id, $node->organization_id);

        if (! request()->user()->can('system.config')) {
            abort(403);
        }

        abort_unless($snapshot->state_node_id === $node->id, 404);

        return response()->json(['valid' => $action->handle($snapshot)]);
    }
}
