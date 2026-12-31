<?php

namespace Modules\Twin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use App\Support\AreaScope;
use App\Support\TwinConsent;
use Illuminate\Http\Request;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Twin\Actions\VerifySnapshotHashAction;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Queries\GetTargetLevelHandler;
use Modules\Twin\Queries\GetTargetLevelQuery;
use Modules\Twin\Queries\GetTwinHistoryMatrixHandler;
use Modules\Twin\Queries\GetTwinHistoryMatrixQuery;
use Modules\Twin\Queries\GetTwinNodeTimelineHandler;
use Modules\Twin\Queries\GetTwinNodeTimelineQuery;

class TwinNodeController extends Controller
{
    public function myTwin()
    {
        $this->authorize('viewSelf', TwinStateNode::class);

        return view('twin::nodes.my');
    }

    public function history(Request $request, GetTwinHistoryMatrixHandler $handler)
    {
        $this->authorize('viewSelf', TwinStateNode::class);

        $person = $request->user()->person;

        $data = $person
            ? $handler->handle(new GetTwinHistoryMatrixQuery($person->id))
            : ['versions' => [], 'rows' => collect()];

        return view('twin::nodes.history', [
            'person'   => $person,
            'versions' => $data['versions'],
            'rows'     => $data['rows'],
        ]);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', TwinStateNode::class);

        $canViewAll = AreaScope::allOrganizations($request->user()) && $request->user()->can('twin.manage'); // can(): super-admin phải nêu lý do trước

        $cycle = $request->filled('cycle') ? AppraisalCycle::findOrFail((string) $request->query('cycle')) : null;
        $cycle && $this->authorize('view', $cycle);

        $organizations = $canViewAll ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();

        return view('twin::nodes.index', compact('organizations', 'canViewAll', 'cycle'));
    }

    public function show(Request $request, TwinStateNode $node, GetTwinNodeTimelineHandler $handler, GetTargetLevelHandler $targetHandler)
    {
        $this->authorize('view', $node);
        TwinConsent::assertReadable(request()->user(), $node->person_id, $node->organization_id);

        $node->load(['person', 'organization', 'competency', 'currentSnapshot']);
        $snapshots = $handler->handle(new GetTwinNodeTimelineQuery($node));
        $targetCompetency = $targetHandler->handle(new GetTargetLevelQuery($node));

        $isSubjectViewer = $request->user()->person !== null && $request->user()->person->owns($node->person_id);
        $canVerifyHash = $request->user()->can('system.config');

        return view('twin::nodes.show', compact('node', 'snapshots', 'targetCompetency', 'isSubjectViewer', 'canVerifyHash'));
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
