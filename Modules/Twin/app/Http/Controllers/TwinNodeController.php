<?php

namespace Modules\Twin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Queries\GetTargetLevelHandler;
use Modules\Twin\Queries\GetTargetLevelQuery;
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

    public function index(Request $request, ListTwinNodesHandler $handler)
    {
        $this->authorize('viewAny', TwinStateNode::class);

        $canViewAll = $request->user()->can('twin.manage');

        $nodes = $handler->handle(new ListTwinNodesQuery(
            $canViewAll ? null : $request->user()->organization_id,
        ));

        return view('twin::nodes.index', compact('nodes'));
    }

    public function show(TwinStateNode $node, GetTwinNodeTimelineHandler $handler, GetTargetLevelHandler $targetHandler)
    {
        $this->authorize('view', $node);

        $node->load(['person', 'competency', 'currentSnapshot']);
        $snapshots = $handler->handle(new GetTwinNodeTimelineQuery($node));
        $targetCompetency = $targetHandler->handle(new GetTargetLevelQuery($node));

        return view('twin::nodes.show', compact('node', 'snapshots', 'targetCompetency'));
    }
}
