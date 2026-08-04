<?php

namespace Modules\Export\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Modules\Export\Actions\ApproveExportRequestAction;
use Modules\Export\Actions\DownloadExportFileAction;
use Modules\Export\Actions\RejectExportRequestAction;
use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Models\ExportRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportRequestController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewAny', ExportRequest::class);

        $requests = ExportRequest::with(['requestedBy:id,name', 'approvedBy:id,name'])
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('export::requests.index', compact('requests'));
    }

    public function show(ExportRequest $exportRequest)
    {
        $this->authorize('view', $exportRequest);

        $exportRequest->loadMissing(['requestedBy:id,name,email', 'approvedBy:id,name,email']);

        $downloadUrl = null;
        $canDownloadNow = in_array($exportRequest->status, [ExportRequestStatus::Ready, ExportRequestStatus::Downloaded], true)
            && ! $exportRequest->isExpired();

        if ($canDownloadNow) {
            $downloadUrl = URL::temporarySignedRoute(
                'backend.export-requests.download',
                $exportRequest->expires_at,
                ['exportRequest' => $exportRequest->uuid],
            );
        }

        return view('export::requests.show', ['request' => $exportRequest, 'downloadUrl' => $downloadUrl]);
    }

    public function approve(ExportRequest $exportRequest, ApproveExportRequestAction $action): RedirectResponse
    {
        $this->authorize('approve', $exportRequest);

        try {
            $action->handle($exportRequest, auth()->id());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (\Throwable $e) {
            return back()->with('error', 'Đã duyệt nhưng tạo file thất bại: ' . $e->getMessage());
        }

        return redirect()->route('backend.export-requests.show', $exportRequest)->with('success', 'Đã phê duyệt và tạo file export.');
    }

    public function reject(Request $request, ExportRequest $exportRequest, RejectExportRequestAction $action): RedirectResponse
    {
        $this->authorize('approve', $exportRequest);

        $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $action->handle($exportRequest, auth()->id(), $request->input('reason'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('backend.export-requests.show', $exportRequest)->with('success', 'Đã từ chối yêu cầu export.');
    }

    public function download(ExportRequest $exportRequest, DownloadExportFileAction $action): StreamedResponse
    {
        $this->authorize('view', $exportRequest);

        return $action->handle($exportRequest);
    }
}
