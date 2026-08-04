<?php

namespace Modules\DecisionLog\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\DecisionLog\Actions\RecordDecisionAction;
use Modules\DecisionLog\Data\Requests\RecordDecisionData;
use Modules\DecisionLog\Enums\OpenDecisionStatus;
use Modules\DecisionLog\Enums\PriorityBand;
use Modules\DecisionLog\Enums\RegisterSource;
use Modules\DecisionLog\Models\OpenDecision;
use Modules\DecisionLog\Queries\ListOpenDecisionsHandler;
use Modules\DecisionLog\Queries\ListOpenDecisionsQuery;

class OpenDecisionController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(OpenDecision::class, 'open_decision');
    }

    public function index(Request $request, ListOpenDecisionsHandler $handler)
    {
        $validated = $request->validate([
            'register_source' => ['nullable', 'string', 'in:system,iam,comp'],
            'priority_band'    => ['nullable', 'string', 'in:sprint_0,phase_1,phase_2,before_pilot,sau_core'],
            'status'           => ['nullable', 'string', 'in:open,decided,superseded'],
            'search'           => ['nullable', 'string', 'max:100'],
        ]);

        $query = new ListOpenDecisionsQuery(
            registerSource: $validated['register_source'] ?? null,
            priorityBand:   $validated['priority_band'] ?? null,
            status:         $validated['status'] ?? null,
            search:         $validated['search'] ?? null,
        );

        $decisions = $handler->handle($query);

        $sprint0Open = OpenDecision::sprint0()->open()->count();
        $totalOpen   = OpenDecision::open()->count();

        return view('decisionlog::index', [
            'decisions'       => $decisions,
            'sprint0Open'     => $sprint0Open,
            'totalOpen'       => $totalOpen,
            'filters'         => $validated,
            'registerSources' => RegisterSource::cases(),
            'priorityBands'   => PriorityBand::cases(),
            'statuses'        => OpenDecisionStatus::cases(),
        ]);
    }

    public function show(OpenDecision $openDecision)
    {
        $openDecision->loadMissing(['logEntries.decidedByUser:id,name', 'createdByUser:id,name']);

        return view('decisionlog::show', compact('openDecision'));
    }

    public function decide(Request $request, OpenDecision $openDecision, RecordDecisionAction $action): RedirectResponse
    {
        $this->authorize('decide', $openDecision);

        $data = RecordDecisionData::validateAndCreate($request->all());
        $action->handle($openDecision, $data);

        return redirect()->route('backend.open-decisions.show', $openDecision)
            ->with('success', "Đã chốt {$openDecision->code}.");
    }
}
