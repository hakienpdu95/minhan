<?php

namespace Modules\Evidence\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Support\Collection;
use Modules\CompetencyFramework\Models\Criterion;

class ListMappableCriteriaHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        return Criterion::query()
            ->with('proficiencyLevel.competency.domain')
            ->get()
            ->groupBy(fn (Criterion $c) => $c->proficiencyLevel->competency->code . ' — ' . $c->proficiencyLevel->competency->name)
            ->map(fn (Collection $criteria) => $criteria->map(fn (Criterion $c) => [
                'id'    => $c->id,
                'label' => $c->proficiencyLevel->level_code . ' — ' . ($c->name ?: $c->description),
            ]));
    }
}
