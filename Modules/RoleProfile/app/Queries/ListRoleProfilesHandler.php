<?php

namespace Modules\RoleProfile\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\RoleProfile\Models\RoleProfile;

class ListRoleProfilesHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['version', 'status', 'effective_from', 'created_at'];

    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListRoleProfilesQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'created_at';
        $sortDir   = $query->sortDir === 'asc' ? 'asc' : 'desc';

        $q = RoleProfile::query()
            ->withCount(['tasks', 'competencies'])
            ->with(['organization:id,name', 'jobPosition:id,name']);

        if ($query->organizationId !== null) {
            $q->where('organization_id', $query->organizationId);
        }

        if ($query->search !== null && $query->search !== '') {
            $q->whereHas('jobPosition', function ($builder) use ($query) {
                $builder->where('name', 'like', '%' . $query->search . '%');
            });
        }

        if ($query->status !== null && $query->status !== '') {
            $q->where('status', $query->status);
        }

        $q->orderBy($sortField, $sortDir);

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}
