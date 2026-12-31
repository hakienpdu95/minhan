<?php

namespace App\Http\Controllers\Backend;

use App\Enums\CorrectionStatus;
use App\Enums\ReportingPeriodStatus;
use App\Http\Controllers\Controller;
use App\Models\PeriodCorrection;
use App\Models\PersonMerge;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Services\PeriodCorrectionWriter;
use App\Services\PublishedFigures;
use App\Support\CurrentPeriod;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/** Đính chính số tổng hợp toàn tỉnh của kỳ đã chốt: một người lập, người khác duyệt. */
class PeriodCorrectionController extends Controller
{
    public function __construct(private readonly PeriodCorrectionWriter $writer) {}

    public function index(Request $request): View
    {
        $period  = CurrentPeriod::get();
        $drafter = $request->user()->can('reporting_period.submit');

        return view('backend.period-corrections.index', [
            'period'      => $period,
            'corrections' => $period ? $this->visible($request)->where('period_id', $period->id)->with(['creator:id,name', 'approver:id,name'])->withCount('items')->orderByDesc('number')->get() : collect(),
            'mayCreate'   => $drafter && $period?->status === ReportingPeriodStatus::Locked,
            'merges'      => $drafter && $period ? PersonMerge::awaitingCorrection($period->id)->count() : 0,
        ]);
    }

    public function show(Request $request, string $correction): View
    {
        $correction = $this->find($request, $correction);

        return view('backend.period-corrections.show', ['correction' => $correction, 'names' => $this->cells($correction->period)->pluck('label', 'cell'), 'me' => $request->user()]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $period = CurrentPeriod::get();
        if ($period?->status !== ReportingPeriodStatus::Locked) {
            return redirect()->route('backend.period-corrections.index')->withErrors('Chỉ đính chính kỳ đã chốt. Hãy chọn kỳ đã chốt.');
        }

        return $this->form($period, null);
    }

    public function edit(Request $request, string $correction): View
    {
        $correction = $this->find($request, $correction);
        abort_unless($correction->status === CorrectionStatus::Draft && $correction->created_by === $request->user()->id, 403, 'Chỉ người lập sửa được bản đang lập.');

        return $this->form($correction->period, $correction);
    }

    public function store(Request $request): RedirectResponse
    {
        $data   = $this->validated($request, ['period_id' => ['required', 'uuid'], 'merges' => ['nullable', 'boolean']]);
        $period = ReportingPeriod::findOrFail($data['period_id']);
        $merges = $request->boolean('merges') ? PersonMerge::awaitingCorrection($period->id)->pluck('id')->all() : [];

        return $this->attempt(fn () => $this->writer->create($period, $data['reason'], $data['reference'] ?? null, $data['items'], $merges, $request->user()), 'Đã lưu bản đính chính. Kiểm tra lại rồi gửi duyệt.');
    }

    public function update(Request $request, string $correction): RedirectResponse
    {
        $correction = $this->find($request, $correction);
        $data       = $this->validated($request);

        return $this->attempt(function () use ($correction, $data, $request) {
            $this->writer->update($correction, $data['reason'], $data['reference'] ?? null, $data['items'], $request->user());

            return $correction;
        }, 'Đã lưu bản đính chính.');
    }

    public function destroy(Request $request, string $correction): RedirectResponse
    {
        $correction = $this->find($request, $correction);
        try {
            $this->writer->delete($correction, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('backend.period-corrections.index', ['period' => $correction->period_id])->with('success', 'Đã xóa bản đính chính đang lập.');
    }

    public function submit(Request $request, string $correction): RedirectResponse
    {
        return $this->move($request, $correction, fn ($c) => $this->writer->submit($c, $request->user()), 'Đã gửi duyệt.');
    }

    public function approve(Request $request, string $correction): RedirectResponse
    {
        return $this->move($request, $correction, fn ($c) => $this->writer->approve($c, $request->user()), 'Đã duyệt. Báo cáo của kỳ hiện số sau đính chính, kèm số gốc.');
    }

    public function return(Request $request, string $correction): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.*' => 'Cần nêu lý do trả lại (5-500 ký tự).'])['reason'];

        return $this->move($request, $correction, fn ($c) => $this->writer->return($c, $reason, $request->user()), 'Đã trả lại cho người lập.');
    }

    private function form(ReportingPeriod $period, ?PeriodCorrection $correction): View
    {
        $rows = old('items', $correction?->items->map(fn ($item) => ['cell' => $item->cell(), 'value' => (int) $item->corrected_value, 'evidence' => $item->evidence_ref])->all() ?? [['cell' => '', 'value' => '', 'evidence' => '']]);

        return view('backend.period-corrections.form', [
            'period'     => $period,
            'correction' => $correction,
            'cells'      => $this->cells($period)->whereNotNull('original')->values(),
            'rows'       => array_values(is_array($rows) ? $rows : []),
            'merges'     => $correction ? 0 : PersonMerge::awaitingCorrection($period->id)->count(),
        ]);
    }

    /** @return Collection<int, array{cell: string, label: string, original: ?int}> các con số toàn tỉnh đã công bố */
    private function cells(ReportingPeriod $period): Collection
    {
        return app(PublishedFigures::class)->of($period, ReportingPeriodSnapshot::PROVINCE)->map(fn ($c) => [
            'cell' => "{$c->dimension}|{$c->item_key}|{$c->metric}", 'label' => PublishedFigures::label($c->dimension, $c->item_key, $c->metric, $c->item_name), 'original' => $c->original,
        ])->toBase();
    }

    private function validated(Request $request, array $more = []): array
    {
        $data = $request->validate($more + [
            'reason' => ['required', 'string', 'min:10', 'max:1000'], 'reference' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1', 'max:200'], 'items.*.cell' => ['required', 'string', 'max:160', 'distinct'],
            'items.*.value' => ['required', 'integer', 'min:0', 'max:999999999'], 'items.*.evidence' => ['required', 'string', 'max:255'],
        ], [
            'reason.*' => 'Nêu lý do đính chính, từ 10 ký tự.', 'items.required' => 'Chọn ít nhất một con số cần đính chính.', 'items.*.cell.distinct' => 'Mỗi con số chỉ ghi một dòng.',
            'items.*.cell.*' => 'Chọn con số cần đính chính ở mọi dòng.', 'items.*.value.*' => 'Số sau đính chính phải là số nguyên từ 0.', 'items.*.evidence.*' => 'Mỗi con số phải có căn cứ.',
        ]);
        $data['items'] = array_values(array_map(fn ($item) => ['value' => (int) $item['value']] + $item, $data['items']));

        return $data;
    }

    /** Bản chưa duyệt chỉ người lập kỳ và người duyệt thấy; người xem số liệu chỉ thấy bản đã duyệt. */
    private function visible(Request $request)
    {
        return PeriodCorrection::query()->when(! $request->user()->canAny(['reporting_period.submit', 'reporting_period.approve']), fn ($q) => $q->where('status', CorrectionStatus::Approved));
    }

    private function find(Request $request, string $id): PeriodCorrection
    {
        $correction = $this->visible($request)->with(['period', 'items', 'creator:id,name', 'approver:id,name'])->findOrFail($id);
        CurrentPeriod::remember($correction->period_id);

        return $correction;
    }

    private function move(Request $request, string $id, Closure $action, string $message): RedirectResponse
    {
        $correction = $this->find($request, $id);

        return $this->attempt(function () use ($correction, $action) {
            $action($correction);

            return $correction;
        }, $message);
    }

    private function attempt(Closure $action, string $message): RedirectResponse
    {
        try {
            $correction = $action();
        } catch (DomainException $e) {
            return back()->withErrors($e->getMessage())->withInput();
        }

        return redirect()->route('backend.period-corrections.show', $correction)->with('success', $message);
    }
}
