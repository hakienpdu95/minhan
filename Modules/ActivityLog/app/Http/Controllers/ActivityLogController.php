<?php

namespace Modules\ActivityLog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\ActivityLog\Models\ActivityLogContext;
use Modules\ActivityLog\Models\ActivityLogHttp;
use App\Shared\Tenancy\TenantContext;

class ActivityLogController extends Controller
{
    public function index(): \Illuminate\View\View
    {
        return view('activitylog::logs.index');
    }

    public function show(Request $request, string $log): \Illuminate\View\View
    {
        // Ngoài phạm vi thì báo như không có.
        $log = ActivityLog::readableBy($request->user())->findOrFail($log);

        $contexts = ActivityLogContext::where('log_id', $log->id)->orderBy('key_name')->get();
        $http     = ActivityLogHttp::where('log_id', $log->id)->first();

        $sameRequest = $log->request_id
            ? ActivityLog::readableBy($request->user())->where('request_id', $log->request_id)->where('id', '!=', $log->id)
                         ->orderBy('created_at')
                         ->get(['id', 'module', 'action', 'level', 'created_at'])
            : collect();

        $subjectHistory = ($log->subject_type && $log->subject_id)
            ? ActivityLog::readableBy($request->user())->where('subject_type', $log->subject_type)
                         ->where('subject_id', $log->subject_id)
                         ->where('id', '!=', $log->id)
                         ->orderByDesc('created_at')->limit(10)
                         ->get(['id', 'module', 'action', 'level', 'created_at'])
            : collect();

        return view('activitylog::logs.show',
            compact('log', 'contexts', 'http', 'sameRequest', 'subjectHistory'));
    }

    public function export(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'module'    => 'nullable|string|max:64',
            'action'    => 'nullable|string|max:128',
            'level_min' => 'nullable|integer|min:1|max:5',
            'actor_id'  => 'nullable|integer',
            'date_from' => 'nullable|date',
            'date_to'   => 'nullable|date',
            'search'    => 'nullable|string|max:100',
        ]);

        $key = (string) Str::uuid();
        // Chạy ở hàng đợi, không còn phiên đăng nhập: chốt phạm vi được đọc ngay tại đây.
        $unit = TenantContext::isSet() ? TenantContext::getOrganizationId() : null;
        $auditor = ActivityLog::auditsEverything($request->user());
        abort_if($unit === null && ! $auditor, 403, 'Tài khoản chưa thuộc tổ chức nào.');
        Cache::put("actlog:export-owner:{$key}", $request->user()->id, 7200);
        \Modules\ActivityLog\Actions\ExportActivityLogsAction::dispatch($filters, $key, $unit, $auditor)
            ->onQueue(config('activitylog_module.queue', 'actlog'));

        return response()->json(['key' => $key]);
    }

    public function downloadExport(string $key): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        abort_unless(Cache::get("actlog:export-owner:{$key}") === auth()->id(), 404, 'File không tồn tại hoặc đã hết hạn.');
        $path = Cache::get("actlog:export:{$key}");
        abort_unless($path && file_exists($path), 404, 'File không tồn tại hoặc đã hết hạn.');

        return response()->download($path)->deleteFileAfterSend();
    }
}
