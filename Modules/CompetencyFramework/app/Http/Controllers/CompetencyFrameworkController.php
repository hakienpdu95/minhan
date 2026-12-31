<?php

namespace Modules\CompetencyFramework\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\AreaScope;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Actions\CreateNewFrameworkVersionAction;
use Modules\CompetencyFramework\Actions\DestroyCompetencyFrameworkAction;
use Modules\CompetencyFramework\Actions\StoreCompetencyFrameworkAction;
use Modules\CompetencyFramework\Data\StoreCompetencyFrameworkData;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\CompetencyFramework\Models\CompetencyDomain;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\CompetencyFramework\Services\FrameworkImporter;
use Modules\CompetencyFramework\Services\FrameworkList;
use Modules\CompetencyFramework\Services\FrameworkLookup;
use Modules\CompetencyFramework\Services\FrameworkUsage;

class CompetencyFrameworkController extends Controller
{
    // Không dùng authorizeResource(): mapping mặc định edit->'update' không khớp mô hình
    // quyền bất đối xứng của phân hệ này (role_profile.manage_own chỉ được XEM, không được
    // SỬA từ điển toàn cục — khác RoleProfilePolicy nơi update() ~ view()). Authorize thủ
    // công theo đúng ability cho từng action.

    public function index(Request $request): View
    {
        $this->authorize('viewAny', CompetencyFramework::class);

        return view('competencyframework::competency-frameworks.index', ['rows' => FrameworkList::rows($request->user(), FrameworkUsage::profileCounts($this->usageScope($request)))]);
    }

    public function create(): View
    {
        $this->authorize('create', CompetencyFramework::class);

        return view('competencyframework::competency-frameworks.create', ['owners' => CompetencyFramework::owners()]);
    }

    public function store(Request $request, StoreCompetencyFrameworkAction $action): RedirectResponse
    {
        $this->authorize('create', CompetencyFramework::class);

        $data      = StoreCompetencyFrameworkData::validateAndCreate($request->all());
        $framework = $action->handle($data);

        return redirect()->route('backend.competency-frameworks.edit', $framework)
            ->with('success', 'Khung năng lực "' . $framework->code . '" phiên bản "' . $framework->version . '" đã được tạo.');
    }

    /** Một trang cho cả sửa thông tin, duyệt và đọc nội dung; mọi trạng thái đều mở được. */
    public function edit(Request $request, CompetencyFramework $competency_framework): View
    {
        $this->authorize('view', $competency_framework);
        $filters = $request->validate(FrameworkLookup::RULES);

        $groups   = FrameworkContent::groups($competency_framework);
        $editable = $competency_framework->status->isEditable() && $request->user()->can('update', $competency_framework);

        return view('competencyframework::competency-frameworks.edit', [
            'editable'  => $editable,
            // Có phiên bản khác thì chủ của khung đã cố định, không hiện ô chọn.
            'owners'    => $editable && ! $competency_framework->hasOtherVersions() ? CompetencyFramework::owners() : null,
            'usage'     => FrameworkUsage::of($competency_framework, $this->usageScope($request)),
            'nextRefs'  => $editable ? FrameworkContent::nextRefs($groups) : [],
            'framework' => $competency_framework->load(['organization', 'submitter:id,name', 'approver:id,name'])->loadCount('frameworkCompetencies'),
            'missing'   => $competency_framework->status->isEditable() ? $competency_framework->missingForReview() : [],
            'groups'    => $groups,
            'filters'   => $filters,
            'standards' => FrameworkLookup::standards($competency_framework, $filters + ['per_page' => 100], publicOnly: false)->withQueryString(),
        ]);
    }

    /** Thêm một Bộ chuẩn bằng tay; ghi qua bộ nhập file nên cùng quy tắc cấp mã và khóa. */
    public function addStandard(Request $request, CompetencyFramework $competency_framework, FrameworkImporter $importer): RedirectResponse
    {
        $this->authorize('update', $competency_framework);
        $code = ['string', 'max:50', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/D'];
        $data = $request->validate([
            'group'      => ['nullable', 'string', Rule::in(FrameworkContent::groups($competency_framework)->pluck('code'))],
            'group_code' => ['nullable', 'required_without:group', ...$code],
            'group_name' => ['nullable', 'required_without:group', 'string', 'max:255'],
            'ref_code'   => ['required', ...$code],
            'name'       => ['required', 'string', 'max:255'],
            'definition' => ['required', 'string', 'max:5000', Rule::notIn([CompetencyFramework::NO_DEFINITION])],
        ], [
            'group.*' => 'Chọn nhóm đang có trong khung.', 'group_code.*' => 'Nhập mã nhóm mới, chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang.', 'group_name.*' => 'Nhập tên nhóm mới.',
            'ref_code.*' => 'Nhập mã Bộ chuẩn, chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang.', 'name.*' => 'Nhập tên Bộ chuẩn, tối đa 255 ký tự.', 'definition.*' => 'Nhập định nghĩa của Bộ chuẩn, tối đa 5000 ký tự.',
        ]);

        return $this->attempt($competency_framework, "Đã thêm \"{$data['name']}\" vào khung.", function () use ($competency_framework, $data, $importer, $request) {
            $competency_framework->assertEditable();
            $domain = CompetencyDomain::withTrashed()->where('code', $data['group'] ?? $data['group_code'])->first();
            if (! isset($data['group']) && $domain && $domain->name !== $data['group_name']) {
                throw new DomainException("Mã nhóm {$domain->code} đang là của nhóm \"{$domain->name}\". Hãy dùng mã khác.");
            }
            $same = $domain?->competencies()->withTrashed()->where('code', $data['ref_code'])->first();
            if ($same && $competency_framework->competencyVersions()->where('competency_id', $same->id)->exists()) {
                throw new DomainException("Khung đã có Bộ chuẩn {$same->code} – {$same->name}.");
            }
            // Cùng mã và tên thì là đưa lại Bộ chuẩn đã gỡ; khác tên thì gần như chắc là gõ trùng mã.
            if ($same && $same->name !== $data['name']) {
                throw new DomainException("Mã {$same->code} đang là của Bộ chuẩn \"{$same->name}\". Hãy dùng mã khác.");
            }
            $importer->import([
                'format'    => FrameworkContent::FORMAT,
                'framework' => $competency_framework->only(['code', 'version']),
                'standards' => [['ref_code' => $data['ref_code'], 'group' => ['code' => $domain?->code ?? $data['group_code'], 'name' => $domain?->name ?? $data['group_name']], 'name' => $data['name'], 'definition' => $data['definition']]],
            ], $request->user()->id);
        });
    }

    /** Nhập định nghĩa và mô tả riêng từng mức ngay trên trang. Ghi qua bộ nhập file, nên Bộ chuẩn dùng chung với khung khác được nhân bản như khi nạp file. */
    public function updateStandard(Request $request, CompetencyFramework $competency_framework, string $code, FrameworkImporter $importer): RedirectResponse
    {
        $this->authorize('update', $competency_framework);
        $data = $request->validate([
            'definition' => ['required', 'string', 'max:5000', Rule::notIn([CompetencyFramework::NO_DEFINITION])],
            'levels'     => ['array:1,2,3,4,5'],
            'levels.*'   => ['nullable', 'string', 'max:5000'],
        ], ['definition.*' => 'Nhập định nghĩa của Bộ chuẩn, tối đa 5000 ký tự.', 'levels.*' => 'Mô tả mỗi mức tối đa 5000 ký tự.']);
        $links = $competency_framework->frameworkCompetencies()->with('competencyVersion.competency')->orderBy('sort_order')->orderBy('id')->get();
        $codes = $links->map(fn ($link) => $link->competencyVersion->competency->open_code);
        $at    = $codes->search($code);
        abort_if($at === false, 404);

        $response = $this->attempt($competency_framework, "Đã lưu \"{$links[$at]->competencyVersion->name}\".", function () use ($competency_framework, $code, $data, $importer, $request) {
            $competency_framework->assertEditable();
            // Để trống mô tả của mức nào thì mức đó dùng mô tả chung của thang 5 mức.
            $levels = collect($data['levels'] ?? [])->map(fn ($text, $value) => ['level' => "L{$value}", 'behavior' => filled($text) ? $text : ProficiencyScale::from((int) $value)->defaults()['behavior']])->values()->all();
            $importer->import([
                'format'    => FrameworkContent::FORMAT,
                'framework' => $competency_framework->only(['code', 'version']),
                'standards' => [['code' => $code, 'definition' => $data['definition'], 'levels' => $levels]],
            ], $request->user()->id);
        });
        // Bộ chuẩn chưa có định nghĩa kế tiếp, tính từ chỗ vừa lưu.
        $next = $links->slice($at + 1)->concat($links->take($at))->first(fn ($link) => $link->competencyVersion->definition === CompetencyFramework::NO_DEFINITION);

        return $request->boolean('next') && $next && ! $response->getSession()->has('errors') ? $response->with('open', $next->competencyVersion->competency->open_code) : $response;
    }

    public function removeStandard(CompetencyFramework $competency_framework, string $code): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        return $this->attempt($competency_framework, 'Đã gỡ Bộ chuẩn khỏi khung.', fn () => $competency_framework->removeStandard($code));
    }

    /** Thông tin ban hành của bản nháp. */
    public function update(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        return $this->attempt($competency_framework, 'Đã lưu thông tin khung.', function () use ($request, $competency_framework) {
            $data = $request->validate([
                'owner'          => ['sometimes', 'required', CompetencyFramework::ownerRule()],
                'name'           => ['required', 'string', 'max:255'],
                'description'    => ['nullable', 'string', 'max:5000'],
                'legal_basis'    => ['nullable', 'string', 'max:500'],
                'effective_from' => ['nullable', 'date_format:Y-m-d'],
                'effective_to'   => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            ], [
                'owner.*'                     => 'Chọn tổ chức của khung, hoặc dùng chung.',
                'name.required'               => 'Nhập tên khung.',
                'effective_to.after_or_equal' => 'Ngày hết hiệu lực phải từ ngày hiệu lực trở đi.',
            ]);
            if (isset($data['owner'])) {
                $data['organization_id'] = CompetencyFramework::ownerId($data['owner']);
                unset($data['owner']);
            }
            DB::transaction(function () use ($competency_framework, $data) {
                $competency_framework->fill($data);
                $to   = $competency_framework->getDirty();
                $from = array_intersect_key($competency_framework->getRawOriginal(), $to);
                $competency_framework->save();
                $to && ActivityLogger::record('competency', 'framework.updated', $competency_framework, ['actor_id' => auth()->id(), 'from' => $from, 'to' => $to]);
            });
        });
    }

    public function submit(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        return $this->attempt($competency_framework, 'Đã gửi duyệt. Khung bị khóa cho đến khi được duyệt hoặc trả lại.', fn () => $competency_framework->submit($request->user()));
    }

    public function approve(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('approve', $competency_framework);

        return $this->attempt($competency_framework, 'Đã duyệt. Khung đang hiệu lực và được công bố ở trang tra cứu.', fn () => $competency_framework->approve($request->user()));
    }

    public function sendBack(Request $request, CompetencyFramework $competency_framework): RedirectResponse
    {
        $this->authorize('approve', $competency_framework);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.*' => 'Nhập lý do trả lại, tối đa 500 ký tự.'])['reason'];

        return $this->attempt($competency_framework, 'Đã trả lại bản nháp.', fn () => $competency_framework->returnToDraft($request->user(), $reason));
    }

    private function attempt(CompetencyFramework $framework, string $message, Closure $action): RedirectResponse
    {
        // Giữ bộ lọc đang xem.
        $back = redirect()->route('backend.competency-frameworks.edit', [$framework, ...request()->query->all()]);
        try {
            $action();
        } catch (DomainException $e) {
            return $back->withErrors($e->getMessage())->withInput();
        }

        return $back->with('success', $message);
    }

    // ── POST tạo phiên bản mới ────────────────────────────────────────────────

    public function newVersion(Request $request, CompetencyFramework $competency_framework, CreateNewFrameworkVersionAction $action): RedirectResponse
    {
        $this->authorize('update', $competency_framework);

        $request->validate([
            'version' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', Rule::unique('competency_frameworks')->where('code', $competency_framework->code)],
        ], [
            'version.unique' => 'Phiên bản này đã có.',
            'version.*'      => 'Số phiên bản tối đa 20 ký tự, chỉ gồm chữ không dấu, số, dấu chấm, gạch ngang.',
        ]);

        $newFramework = $action->handle($competency_framework, $request->string('version')->toString());

        return redirect()->route('backend.competency-frameworks.edit', $newFramework)
            ->with('success', 'Đã tạo phiên bản mới "' . $newFramework->version . '" từ "' . $competency_framework->version . '".');
    }

    public function destroy(CompetencyFramework $competency_framework, DestroyCompetencyFrameworkAction $action): RedirectResponse
    {
        $this->authorize('delete', $competency_framework);

        try {
            $version = $action->handle($competency_framework);
        } catch (DomainException $e) {
            return redirect()->route('backend.competency-frameworks.index')->with('error', $e->getMessage());
        }

        return redirect()->route('backend.competency-frameworks.index')
            ->with('success', 'Đã xóa khung năng lực phiên bản "' . $version . '".');
    }

    /** Người của một tổ chức chỉ thấy hồ sơ vị trí của tổ chức mình. */
    private function usageScope(Request $request): ?string
    {
        $user = $request->user();

        return AreaScope::allOrganizations($user) ? null : (string) $user->organization_id;
    }
}
