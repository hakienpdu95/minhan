<?php

namespace Modules\RoleProfile\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\RoleProfile\Models\JobCategory;

class ListJobCategoriesHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        return JobCategory::query()->orderBy('code')->get();
    }
}
