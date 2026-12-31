<?php

namespace Modules\RulesEngine\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RulesEngine\Actions\CreateNewRuleVersionAction;
use Modules\RulesEngine\Actions\StoreScoringRuleVersionAction;
use Modules\RulesEngine\Data\StoreScoringRuleVersionData;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;

class ScoringRuleVersionController extends Controller
{
    public function store(Request $request, ScoringRuleFamily $family, StoreScoringRuleVersionAction $action): RedirectResponse
    {
        $this->authorize('update', $family);

        $data = StoreScoringRuleVersionData::validateAndCreate($request->all());

        $version = $this->safelyCreate(fn () => $action->handle($family, $data));

        return redirect()->route('backend.scoring-rule-families.edit', $family)
            ->with('success', 'Đã tạo phiên bản quy tắc "' . $version->version_number . '".');
    }

    public function newVersion(ScoringRuleFamily $family, ScoringRuleVersion $version, CreateNewRuleVersionAction $action): RedirectResponse
    {
        $this->authorize('update', $family);

        abort_unless($version->rule_family_id === $family->id, 404);

        $newVersion = $this->safelyCreate(fn () => $action->handle($version));

        return redirect()->route('backend.scoring-rule-families.edit', $family)
            ->with('success', 'Đã nhân bản phiên bản "' . $newVersion->version_number . '" từ "' . $version->version_number . '".');
    }

    private function safelyCreate(callable $create): ScoringRuleVersion
    {
        try {
            return $create();
        } catch (QueryException $e) {
            if ((string) ($e->errorInfo[1] ?? null) === '1062') {
                throw ValidationException::withMessages([
                    'version_number' => 'Có xung đột khi cấp số phiên bản tự động (có thể do 2 yêu cầu trùng lúc) — vui lòng thử lại.',
                ]);
            }

            throw $e;
        }
    }

    public function destroy(ScoringRuleFamily $family, ScoringRuleVersion $version): RedirectResponse
    {
        $this->authorize('update', $family);

        abort_unless($version->rule_family_id === $family->id, 404);
        if (! $version->status->isEditable() || CompetencyFramework::where('scoring_rule_version_id', $version->id)->exists()) {
            throw ValidationException::withMessages(['version_number' => 'Chỉ xóa được bản nháp chưa gắn với khung năng lực nào.']);
        }

        DB::transaction(function () use ($version) {
            $version->delete();
            ActivityLogger::record('rules', 'version.deleted', $version, ['version' => $version->version_number]);
        });

        return redirect()->route('backend.scoring-rule-families.edit', $family)
            ->with('success', 'Đã xóa phiên bản quy tắc.');
    }
}
