<?php

namespace App\Http\Controllers\Backend;

use App\Enums\CorrectionStatus;
use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\PeriodCorrection;
use App\Models\ReportingPeriod;
use App\Services\PeriodNotifier;
use App\Services\PeriodOverview;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\ActivityLog\Core\ActivityLogger;

class ReportingPeriodController extends Controller
{
    public function index(Request $request, PeriodOverview $overview): View
    {
        return view('backend.reporting-periods.index', [
            'rows'    => $overview->rows($request->user()),
            'presets' => $request->user()->can('reporting_period.submit') ? $overview->presets() : [],
        ]);
    }

    public function show(ReportingPeriod $period, PeriodOverview $overview): View
    {
        $locked = $period->status === ReportingPeriodStatus::Locked;

        return view('backend.reporting-periods.show', [
            'period'  => $period->load(['submitter:id,name', 'approver:id,name']),
            'note'    => $overview->note($period),
            'rows'    => $locked ? [] : $overview->open($period),
            'corrections' => $locked ? PeriodCorrection::where('period_id', $period->id)->where('status', CorrectionStatus::Approved)->count() : 0,
            'figures' => $locked ? $overview->locked(collect([$period->id]))->get($period->id, []) : [],
        ]);
    }

    public function store(Request $request, PeriodNotifier $notifier): RedirectResponse
    {
        $period = ReportingPeriod::create($request->validate([
            'code'      => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/D', 'not_regex:/^MOCK-/i', 'unique:reporting_periods,code'],
            'name'      => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on'   => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'due_on'    => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [
            'due_on.*'               => 'Hạn nộp phải là một ngày từ đầu kỳ trở đi.',
            'code.unique'            => 'Mã kỳ đã tồn tại.',
            'code.not_regex'         => 'Mã bắt đầu bằng MOCK- dành cho kỳ giả lập.',
            'code.regex'             => 'Mã kỳ chỉ gồm chữ không dấu, số, dấu chấm và gạch.',
            'ends_on.after_or_equal' => 'Ngày cuối kỳ phải sau hoặc bằng ngày đầu kỳ.',
        ]));

        $notifier->opened($period);

        return redirect()->route('backend.reporting-periods.show', $period)->with('success', "Đã lập {$period->name}. Các đơn vị bắt đầu nhập số liệu được.");
    }

    public function due(Request $request, ReportingPeriod $period): RedirectResponse
    {
        $due = $request->validate(['due_on' => ['nullable', 'date_format:Y-m-d']], ['due_on.*' => 'Hạn nộp phải là một ngày.'])['due_on'] ?? null;

        return $this->attempt(fn () => DB::transaction(function () use ($request, $period, $due) {
            $fresh = ReportingPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail();
            $from  = $fresh->due_on?->toDateString();
            $fresh->update(['due_on' => $due]);
            ActivityLogger::record('reporting', 'reporting_period.due_changed', $fresh, ['actor_id' => $request->user()->id, 'from' => $from, 'to' => $due]);
        }), $due ? 'Đã đặt hạn nộp.' : 'Đã bỏ hạn nộp.');
    }

    public function submit(Request $request, ReportingPeriod $period): RedirectResponse
    {
        return $this->attempt(fn () => $period->submit($request->user()), "Đã gửi duyệt {$period->name}. Trong lúc chờ duyệt không ai sửa được số liệu.");
    }

    public function approve(Request $request, ReportingPeriod $period): RedirectResponse
    {
        return $this->attempt(fn () => $period->approve($request->user()), "Đã chốt {$period->name}. Số liệu đã được lưu cố định.");
    }

    public function returnToDraft(Request $request, ReportingPeriod $period): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']], ['reason.*' => 'Cần nêu lý do trả lại (5-255 ký tự).'])['reason'];

        return $this->attempt(fn () => $period->returnToDraft($request->user(), $reason), "Đã trả lại {$period->name}. Các đơn vị sửa được số liệu trở lại.");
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
