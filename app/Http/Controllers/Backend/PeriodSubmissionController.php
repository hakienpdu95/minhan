<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ReportingPeriodStatus;
use App\Enums\SubmissionStream;
use App\Http\Controllers\Controller;
use App\Models\PeriodSubmission;
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Services\PeriodSubmissions;
use App\Support\CurrentPeriod;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Đơn vị nộp phần số liệu của mình; nơi nhận nhận hoặc trả lại. */
class PeriodSubmissionController extends Controller
{
    public function __construct(private readonly PeriodSubmissions $submissions) {}

    public function index(Request $request): View
    {
        $period = CurrentPeriod::get();
        $user   = $request->user();
        $mine   = [];
        foreach ($period ? $this->submissions->unitsOf($user) : [] as $unit) {
            $mine[] = $unit + ['counts' => $this->submissions->countsOf($period, $unit['stream'], $unit['key']),
                'submission' => PeriodSubmission::with(['submitter:id,name', 'returner:id,name', 'accepter:id,name'])->where('period_id', $period->id)->where('stream', $unit['stream'])->where('scope_key', $unit['key'])->first()];
        }
        $incoming = $period ? $this->submissions->reviewable($user)->where('period_id', $period->id)->with(['submitter:id,name', 'organization:id,name'])
            ->orderByRaw("FIELD(status, 'submitted', 'returned', 'accepted')")->orderByDesc('submitted_at')->paginate(50)->withQueryString() : null;

        return view('backend.period-submissions.index', [
            'period'   => $period,
            'editable' => $period?->status === ReportingPeriodStatus::Draft,
            'mine'     => $mine,
            'incoming' => $incoming,
            'reviews'  => collect(SubmissionStream::cases())->contains(fn ($stream) => $user->hasRole('super-admin') || $user->checkPermissionTo($stream->reviewPermission()->value)),
            'wards'    => $incoming ? Ward::whereIn('ward_code', $incoming->pluck('ward_code')->filter())->pluck('name', 'ward_code') : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['period_id' => ['required', 'uuid'], 'stream' => ['required', Rule::enum(SubmissionStream::class)], 'key' => ['required', 'string', 'max:36']]);

        return $this->attempt(fn () => $this->submissions->submit(ReportingPeriod::findOrFail($data['period_id']), SubmissionStream::from($data['stream']), $data['key'], $request->user()),
            'Đã nộp. Muốn sửa số liệu thì bấm Mở lại để sửa.');
    }

    public function reopen(Request $request, PeriodSubmission $submission): RedirectResponse
    {
        $reason = $this->reason($request);

        return $this->attempt(fn () => $this->submissions->reopen($submission, $reason, $request->user()), 'Đã mở lại. Sửa xong nhớ nộp lại.');
    }

    public function return(Request $request, PeriodSubmission $submission): RedirectResponse
    {
        $reason = $this->reason($request);

        return $this->attempt(fn () => $this->submissions->return($submission, $reason, $request->user()), 'Đã trả lại. Đơn vị sửa được số liệu trở lại.');
    }

    public function accept(Request $request, PeriodSubmission $submission): RedirectResponse
    {
        return $this->attempt(fn () => $this->submissions->accept($submission, $request->user()), 'Đã nhận số liệu của đơn vị.');
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.*' => 'Cần nêu lý do (5-500 ký tự).'])['reason'];
    }

    private function attempt(Closure $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('success', $message);
    }
}
