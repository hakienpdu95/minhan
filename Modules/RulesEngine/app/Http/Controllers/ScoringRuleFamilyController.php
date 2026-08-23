<?php

namespace Modules\RulesEngine\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\RulesEngine\Actions\DestroyScoringRuleFamilyAction;
use Modules\RulesEngine\Actions\StoreScoringRuleFamilyAction;
use Modules\RulesEngine\Data\StoreScoringRuleFamilyData;
use Modules\RulesEngine\Enums\RuleTemplateCode;
use Modules\RulesEngine\Enums\ScoringRuleVersionStatus;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class ScoringRuleFamilyController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(ScoringRuleFamily::class, 'scoring_rule_family');
    }

    public function index()
    {
        $totalAll      = ScoringRuleFamily::query()->count();
        $totalVersions = ScoringRuleVersion::query()->count();

        return view('rulesengine::scoring-rule-families.index', compact('totalAll', 'totalVersions'));
    }

    public function create()
    {
        return view('rulesengine::scoring-rule-families.create');
    }

    public function store(Request $request, StoreScoringRuleFamilyAction $action): RedirectResponse
    {
        $data   = StoreScoringRuleFamilyData::validateAndCreate($request->all());
        $family = $action->handle($data);

        return redirect()->route('backend.scoring-rule-families.edit', $family)
            ->with('success', 'Đã tạo họ quy tắc "' . $family->code . '".');
    }

    public function edit(ScoringRuleFamily $scoring_rule_family)
    {
        $scoring_rule_family->load(['versions' => fn ($q) => $q->with('definitions')->orderByDesc('created_at')]);

        $templates = collect(RuleTemplateCode::cases())->map(fn ($t) => [
            'value'       => $t->value,
            'text'        => $t->label(),
            'formula'     => $t->formulaDisplay(),
            'description' => $t->description(),
            'variables'   => $t->requiredVariables(),
        ])->all();
        $statuses = collect(ScoringRuleVersionStatus::cases())->map(fn ($s) => ['value' => $s->value, 'text' => $s->label()])->all();

        return view('rulesengine::scoring-rule-families.edit', [
            'family'            => $scoring_rule_family,
            'templates'         => $templates,
            'statuses'          => $statuses,
            'nextMajorVersion'  => $scoring_rule_family->nextMajorVersion(),
        ]);
    }

    public function destroy(ScoringRuleFamily $scoring_rule_family, DestroyScoringRuleFamilyAction $action): RedirectResponse
    {
        $code = $action->handle($scoring_rule_family);

        return redirect()->route('backend.scoring-rule-families.index')
            ->with('success', 'Đã xóa họ quy tắc "' . $code . '".');
    }
}
