<?php

namespace Modules\CompetencyFramework\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\CompetencyFramework\Services\FrameworkLookup;

/** API tra cứu công khai, chỉ GET, chỉ trả khung đang hiệu lực. Không cần đăng nhập, giới hạn số lần gọi theo nhóm route api. */
class OpenFrameworkApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(array_intersect_key(FrameworkLookup::RULES, array_flip(['version', 'code', 'page', 'per_page'])));
        $page    = CompetencyFramework::published()
            ->when($filters['code'] ?? null, fn ($q, $code) => $q->where('code', $code))
            ->when($filters['version'] ?? null, fn ($q, $version) => $q->where('version', $version))
            ->with('organization')->orderBy('code')->paginate($filters['per_page'] ?? FrameworkLookup::PER_PAGE)
            ->through(fn (CompetencyFramework $framework) => self::header($framework) + ['groups' => FrameworkContent::groups($framework)]);

        return $this->page($page);
    }

    public function standards(Request $request, string $code): JsonResponse
    {
        $filters   = $request->validate(FrameworkLookup::RULES);
        $framework = CompetencyFramework::published()->where('code', $code)->when($filters['version'] ?? null, fn ($q, $version) => $q->where('version', $version))->first();
        if ($framework === null) {
            return response()->json(['message' => 'Không có khung này ở trạng thái hiệu lực.'], 404);
        }

        return $this->page(FrameworkLookup::standards($framework, $filters), ['framework' => self::header($framework)]);
    }

    /** Không để trong FrameworkContent::header(): file xuất ra không mang theo tổ chức, vì tổ chức khác nhau ở mỗi máy. */
    private static function header(CompetencyFramework $framework): array
    {
        return FrameworkContent::header($framework) + ['organization' => $framework->organization?->name];
    }

    private function page($page, array $extra = []): JsonResponse
    {
        return response()->json($extra + [
            'data' => $page->items(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ], options: JSON_UNESCAPED_UNICODE);
    }
}
