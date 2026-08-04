<?php

namespace Modules\DecisionLog\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\DecisionLog\Enums\PriorityBand;
use Modules\DecisionLog\Models\OpenDecision;

class ListOpenDecisionsHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['code', 'priority_band', 'status', 'deadline_label'];

    /** Thứ tự ưu tiên đọc — không alphabetical, khớp §2.2 (Sprint-0 trước tiên). */
    private const PRIORITY_ORDER = [
        PriorityBand::Sprint0->value     => 0,
        PriorityBand::Phase1->value      => 1,
        PriorityBand::Phase2->value      => 2,
        PriorityBand::BeforePilot->value => 3,
        PriorityBand::SauCore->value     => 4,
    ];

    public function handle(QueryInterface $query): Collection
    {
        /** @var ListOpenDecisionsQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'priority_band';
        $sortDir   = $query->sortDir === 'desc' ? 'desc' : 'asc';

        $q = OpenDecision::query()
            ->with(['logEntries' => fn ($r) => $r->latest('decided_at')->limit(1), 'logEntries.decidedByUser:id,name'])
            ->when($query->registerSource, fn (Builder $b, string $v) => $b->where('register_source', $v))
            ->when($query->priorityBand, fn (Builder $b, string $v) => $b->where('priority_band', $v))
            ->when($query->status, fn (Builder $b, string $v) => $b->where('status', $v))
            ->when($query->search, function (Builder $b, string $term): void {
                $like = '%' . $term . '%';
                $b->where(fn (Builder $sub) => $sub->where('code', 'like', $like)->orWhere('question', 'like', $like));
            });

        if ($sortField === 'priority_band') {
            $decisions = $q->get()->sortBy(
                fn (OpenDecision $d) => self::PRIORITY_ORDER[$d->priority_band->value] ?? 99,
                SORT_REGULAR,
                $sortDir === 'desc',
            )->values();
        } else {
            $decisions = $q->orderBy($sortField, $sortDir)->get();
        }

        return $decisions;
    }
}
