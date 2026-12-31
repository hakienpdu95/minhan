<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Backend\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Consent;

use App\Shared\Tenancy\TenantContext;
use App\Support\AreaScope;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Models\ActivityLog;

/** Cho đầu mối quản trị quyền dữ liệu: ai đã rút, khi nào, theo phiếu nào. Không có điểm, cấp độ hay nội dung minh chứng. Mỗi lần xem đều ghi nhật ký. */
class ConsentStatusController extends Controller
{
    use ListsRecords;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $all  = AreaScope::allOrganizations($user);
        abort_unless($all || TenantContext::isSet(), 403, 'Tài khoản chưa thuộc tổ chức nào.');

        // Phiếu được thay bằng phiếu mới cũng có ngày rút, nên chỉ lấy phiếu có lần rút thật trong nhật ký.
        $withdrawn = ActivityLog::query()->action('consent.withdrawn')->where('subject_type', Consent::class);
        $consents  = Consent::query()->whereIn('id', (clone $withdrawn)->select('subject_id'))
            ->where(fn ($q) => $q->whereNotNull('withdrawn_at')->orWhereHas('scopes', fn ($s) => $s->where('is_allowed', false)))
            ->when(! $all, fn ($q) => $q->where('organization_id', TenantContext::getOrganizationId()))
            ->when($this->term(), fn ($q, $term) => $q->where(fn ($w) => $w->where('proof_reference', 'like', $term)->orWhereHas('person', fn ($p) => $p->where('full_name', 'like', $term))))
            ->with(['person:id,full_name', 'organization:id,name', 'scopes'])
            ->orderByDesc('withdrawn_at')->orderByDesc('id')->paginate($this->perPage())->withQueryString();
        $logs = $withdrawn->whereIn('subject_id', $consents->pluck('id'))->with(['contexts', 'causer'])->oldest('id')->get()->keyBy('subject_id');

        DB::transaction(fn () => ActivityLogger::record('privacy', 'consent.status_viewed', null, ['actor_id' => $user->id, 'consent_ids' => $consents->pluck('id')->implode(',')]));

        return response()->view('backend.consent-status.index', ['consents' => $consents, 'logs' => $logs])->header('Cache-Control', 'no-store, private');
    }
}
