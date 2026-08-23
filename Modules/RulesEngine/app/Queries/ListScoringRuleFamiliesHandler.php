<?php

namespace Modules\RulesEngine\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class ListScoringRuleFamiliesHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['code', 'name', 'versions_count', 'created_at'];

    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListScoringRuleFamiliesQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'code';
        $sortDir   = $query->sortDir === 'desc' ? 'desc' : 'asc';

        $q = ScoringRuleFamily::query()->withCount('versions');

        if ($query->search !== null && $query->search !== '') {
            $q->where(function ($builder) use ($query) {
                $builder->where('code', 'like', '%' . $query->search . '%')
                    ->orWhere('name', 'like', '%' . $query->search . '%');
            });
        }

        $q->orderBy($sortField, $sortDir);

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
