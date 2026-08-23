<?php

namespace Modules\Twin\Queries;

use App\Shared\Contracts\QueryInterface;
use Modules\Twin\Models\TwinStateNode;

class GetTwinNodeTimelineQuery implements QueryInterface
{
    public function __construct(
        public readonly TwinStateNode $node,
    ) {}
}
