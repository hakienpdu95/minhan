<?php

namespace Modules\RoleProfile\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\RoleProfile\Models\JobCategory;

class ListJobCategoryChildrenHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListJobCategoryChildrenQuery $query */

        $q = JobCategory::query()->withCount('children')->orderBy('code');

        if ($query->search !== null && $query->search !== '') {
            return $q->where(function ($builder) use ($query) {
                $builder->where('code', 'like', $query->search . '%')
                    ->orWhere('name', 'like', '%' . $query->search . '%');
            })->limit(200)->get();
        }

        return $q->where('parent_id', $query->parentId)->get();
    }
}
