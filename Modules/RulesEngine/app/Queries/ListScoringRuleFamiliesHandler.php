<?php

namespace Modules\RulesEngine\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\RulesEngine\Models\ScoringRuleFamily;

class ListScoringRuleFamiliesHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListScoringRuleFamiliesQuery $query */

        $q = ScoringRuleFamily::query()->withCount('versions');

        if ($query->search !== null && $query->search !== '') {
            $q->where(function ($builder) use ($query) {
                $builder->where('code', 'like', '%' . $query->search . '%')
                    ->orWhere('name', 'like', '%' . $query->search . '%');
            });
        }

        $q->orderBy('code');

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
