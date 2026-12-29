<?php

namespace App\Http\Controllers\Backend;

use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\ReportingPeriod;
use App\Services\PeriodChecklist;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportingPeriodController extends Controller
{
    public function index(PeriodChecklist $checklist): View
    {
        $periods = ReportingPeriod::with(['submitter:id,name', 'approver:id,name'])
            ->withCount('laborProfiles')->orderByDesc('starts_on')->paginate(20);

        return view('backend.reporting-periods.index', [
            'periods'    => $periods,
            'checklists' => $periods->getCollection()->where('status', '!=', ReportingPeriodStatus::Locked)
                ->mapWithKeys(fn (ReportingPeriod $period) => [$period->id => $checklist->for($period)]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $period = ReportingPeriod::create($request->validate([
            'code'      => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/D', 'not_regex:/^MOCK-/i', 'unique:reporting_periods,code'],
            'name'      => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on'   => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [
            'code.unique'            => 'Mã kỳ đã tồn tại.',
            'code.not_regex'         => 'Mã bắt đầu bằng MOCK- dành cho kỳ giả lập.',
            'code.regex'             => 'Mã kỳ chỉ gồm chữ không dấu, số, dấu chấm và gạch.',
            'ends_on.after_or_equal' => 'Ngày cuối kỳ phải sau hoặc bằng ngày đầu kỳ.',
        ]));

        return back()->with('success', "Đã tạo kỳ {$period->code}.");
    }

    public function submit(Request $request, ReportingPeriod $period): RedirectResponse
    {
        return $this->attempt(fn () => $period->submit($request->user()), "Đã gửi duyệt kỳ {$period->code}.");
    }

    public function approve(Request $request, ReportingPeriod $period): RedirectResponse
    {
        return $this->attempt(fn () => $period->approve($request->user()), "Đã chốt kỳ {$period->code}.");
    }

    public function returnToDraft(Request $request, ReportingPeriod $period): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']], ['reason.*' => 'Cần nêu lý do trả lại (5-255 ký tự).'])['reason'];

        return $this->attempt(fn () => $period->returnToDraft($request->user(), $reason), "Đã trả lại kỳ {$period->code}.");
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
