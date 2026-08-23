<?php

namespace Modules\Campaign\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Campaign\Actions\DestroyCampaignAction;
use Modules\Campaign\Actions\StoreCampaignAction;
use Modules\Campaign\Actions\UpdateCampaignAction;
use Modules\Campaign\Data\StoreCampaignData;
use Modules\Campaign\Data\UpdateCampaignData;
use Modules\Campaign\Enums\CampaignStatus;
use Modules\Campaign\Models\PilotCampaign;

class CampaignController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(PilotCampaign::class, 'campaign');
    }

    public function index(Request $request)
    {
        $isGlobalManager = $request->user()->can('campaign.manage');

        $countQuery = PilotCampaign::query();
        if (! $isGlobalManager) {
            $countQuery->where('organization_id', $request->user()->organization_id);
        }

        $counts = $countQuery->selectRaw(
            'COUNT(*) as total_all,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as total_active,
             SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as total_completed',
            [CampaignStatus::Active->value, CampaignStatus::Completed->value]
        )->first();

        $totalAll       = (int) ($counts->total_all ?? 0);
        $totalActive    = (int) ($counts->total_active ?? 0);
        $totalCompleted = (int) ($counts->total_completed ?? 0);

        $organizations = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses      = collect(CampaignStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('campaign::index', compact(
            'totalAll', 'totalActive', 'totalCompleted', 'organizations', 'statuses', 'isGlobalManager'
        ));
    }

    public function create(Request $request)
    {
        $isGlobalManager = $request->user()->can('campaign.manage');
        $organizations   = $isGlobalManager ? Organization::active()->orderBy('name')->get(['id', 'name']) : collect();
        $statuses        = collect(CampaignStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('campaign::create', compact('organizations', 'statuses', 'isGlobalManager'));
    }

    public function store(Request $request, StoreCampaignAction $action): RedirectResponse
    {
        $data     = StoreCampaignData::validateAndCreate($request->all());
        $campaign = $action->handle($request->user(), $data);

        return redirect()->route('backend.campaigns.edit', $campaign)
            ->with('success', 'Chiến dịch "' . $campaign->name . '" đã được tạo thành công.');
    }

    public function edit(PilotCampaign $campaign)
    {
        $campaign->load(['organization:id,name', 'targetPositions', 'eligibilityRules']);
        $statuses = collect(CampaignStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('campaign::edit', compact('campaign', 'statuses'));
    }

    public function update(Request $request, PilotCampaign $campaign, UpdateCampaignAction $action): RedirectResponse
    {
        $data = UpdateCampaignData::validateAndCreate($request->all());
        $action->handle($campaign, $data);

        return redirect()->route('backend.campaigns.edit', $campaign)
            ->with('success', 'Cập nhật chiến dịch thành công.');
    }

    public function destroy(PilotCampaign $campaign, DestroyCampaignAction $action): RedirectResponse
    {
        $name = $action->handle($campaign);

        return redirect()->route('backend.campaigns.index')
            ->with('success', 'Đã xóa chiến dịch "' . $name . '".');
    }
}
