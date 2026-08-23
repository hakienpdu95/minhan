<?php

namespace Modules\Twin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Twin\Actions\VerifySnapshotHashAction;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Queries\GetTargetLevelHandler;
use Modules\Twin\Queries\GetTargetLevelQuery;
use Modules\Twin\Queries\GetTwinHistoryMatrixHandler;
use Modules\Twin\Queries\GetTwinHistoryMatrixQuery;
use Modules\Twin\Queries\GetTwinNodeTimelineHandler;
use Modules\Twin\Queries\GetTwinNodeTimelineQuery;
use Modules\Twin\Queries\ListMyTwinNodesHandler;
use Modules\Twin\Queries\ListMyTwinNodesQuery;
use Modules\Twin\Queries\ListTwinNodesHandler;
use Modules\Twin\Queries\ListTwinNodesQuery;

class TwinNodeController extends Controller
{
    public function myTwin(Request $request, ListMyTwinNodesHandler $handler)
    {
        $this->authorize('viewSelf', TwinStateNode::class);

        $person = $request->user()->person;

        $nodes = $person
            ? $handler->handle(new ListMyTwinNodesQuery($person->id))
            : collect();

        return view('twin::nodes.my', compact('nodes'));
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

    public function index(Request $request, ListTwinNodesHandler $handler)
    {
        $this->authorize('viewAny', TwinStateNode::class);

        $canViewAll = $request->user()->can('twin.manage');

        $nodes = $handler->handle(new ListTwinNodesQuery(
            $canViewAll ? null : $request->user()->organization_id,
        ));

        return view('twin::nodes.index', compact('nodes'));
    }

    public function show(Request $request, TwinStateNode $node, GetTwinNodeTimelineHandler $handler, GetTargetLevelHandler $targetHandler)
    {
        $this->authorize('view', $node);

        $node->load(['person', 'competency', 'currentSnapshot']);
        $snapshots = $handler->handle(new GetTwinNodeTimelineQuery($node));
        $targetCompetency = $targetHandler->handle(new GetTargetLevelQuery($node));

        $isSubjectViewer = $request->user()->person !== null && $request->user()->person->id === $node->person_id;
        $canVerifyHash = $request->user()->can('system.config');

        return view('twin::nodes.show', compact('node', 'snapshots', 'targetCompetency', 'isSubjectViewer', 'canVerifyHash'));
    }

    public function verifyHash(TwinStateNode $node, TwinSnapshot $snapshot, VerifySnapshotHashAction $action)
    {
        $this->authorize('view', $node);

        if (! request()->user()->can('system.config')) {
            abort(403);
        }

        abort_unless($snapshot->state_node_id === $node->id, 404);

        return response()->json(['valid' => $action->handle($snapshot)]);
    }
}
