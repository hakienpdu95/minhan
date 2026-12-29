<?php

namespace Modules\RulesEngine\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\RulesEngine\Actions\DestroyRuleVersionDefinitionAction;
use Modules\RulesEngine\Actions\StoreRuleVersionDefinitionAction;
use Modules\RulesEngine\Data\StoreRuleVersionDefinitionData;
use Modules\RulesEngine\Models\RuleVersionDefinition;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class RuleVersionDefinitionController extends Controller
{
    public function store(Request $request, ScoringRuleFamily $family, ScoringRuleVersion $version, StoreRuleVersionDefinitionAction $action): RedirectResponse
    {
        $this->authorize('update', $family);

        $this->ensureDraft($family, $version);

        $data = StoreRuleVersionDefinitionData::validateAndCreate($request->all());

        $allowed = $version->rule_template_code->requiredVariableCodes();
        if (! in_array($data->variable_code, $allowed, true)) {
            throw ValidationException::withMessages([
                'variable_code' => 'Công thức "' . $version->rule_template_code->label() . '" không định nghĩa biến số "' . $data->variable_code . '". Chỉ được chọn: ' . implode(', ', $allowed) . '.',
            ]);
        }

        if ($version->definitions()->where('variable_code', $data->variable_code)->exists()) {
            throw ValidationException::withMessages([
                'variable_code' => 'Biến số "' . $data->variable_code . '" đã được khai báo cho phiên bản này.',
            ]);
        }

        $action->handle($version, $data);

        return redirect()->route('backend.scoring-rule-families.edit', $family)
            ->with('success', 'Đã thêm biến số.');
    }

    public function destroy(ScoringRuleFamily $family, ScoringRuleVersion $version, RuleVersionDefinition $definition, DestroyRuleVersionDefinitionAction $action): RedirectResponse
    {
        $this->authorize('update', $family);

        $this->ensureDraft($family, $version);
        abort_unless($definition->rule_version_id === $version->id, 404);

        $action->handle($definition);

        return redirect()->route('backend.scoring-rule-families.edit', $family)
            ->with('success', 'Đã xóa biến số.');
    }

    /** Quy tắc đã dùng để chấm điểm thì không được đổi trọng số, nếu không điểm cũ không còn tính lại được. */
    private function ensureDraft(ScoringRuleFamily $family, ScoringRuleVersion $version): void
    {
        abort_unless($version->rule_family_id === $family->id, 404);
        if (! $version->status->isEditable()) {
            throw ValidationException::withMessages(['variable_code' => 'Phiên bản ' . $version->version_number . ' không còn là bản nháp. Hãy tạo phiên bản mới để đổi trọng số.']);
        }
    }
}
