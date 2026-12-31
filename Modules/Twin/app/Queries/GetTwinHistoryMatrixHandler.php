<?php

namespace Modules\Twin\Queries;

use App\Models\Person;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Modules\Twin\Models\TwinStateNode;

class GetTwinHistoryMatrixHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): array
    {
        /** @var GetTwinHistoryMatrixQuery $query */
        $nodes = TwinStateNode::query()
            ->whereIn('person_id', Person::groupOf($query->personId)) // gồm cả dòng đã gộp: lịch sử không được mất
            ->with([
                'competency',
                'organization',
                'snapshots' => fn ($q) => $q->orderBy('version_number')->with(['proficiencyLevel', 'snapshotContext.membership.organization']),
            ])
            ->get();

        $allSnapshots = $nodes->flatMap(fn ($n) => $n->snapshots);
        $minVersion = (int) ($allSnapshots->min('version_number') ?? 0);
        $maxVersion = (int) $allSnapshots->max('version_number');
        $versions = range(0, max(0, $maxVersion - $minVersion));

        $rows = $nodes->map(function ($node) use ($versions, $minVersion) {
            $byVersion = $node->snapshots->keyBy(fn ($s) => $s->version_number - $minVersion);

            return [
                'node'       => $node,
                'competency' => $node->competency,
                'organization' => $node->organization,
                'scores'     => collect($versions)->map(fn ($v) => $byVersion->get($v)),
            ];
        })->values();

        return [
            'versions' => $versions,
            'rows'     => $rows,
        ];
    }
}
