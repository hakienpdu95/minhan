<?php

namespace Modules\Organization\Models;

use App\Foundation\Exceptions\ReadOnlyModelException;
use Illuminate\Database\Eloquent\Builder;
use Modules\Organization\Support\MembershipWriteGuard;

class OrganizationMemberBuilder extends Builder
{
    public function update(array $values = []): int
    {
        $this->assertWriteAllowed();

        return parent::update($values);
    }

    public function delete(): mixed
    {
        $this->assertWriteAllowed();

        return parent::delete();
    }

    private function assertWriteAllowed(): void
    {
        if (MembershipWriteGuard::isActive() || app()->runningInConsole()) {
            return;
        }

        throw new ReadOnlyModelException(
            'OrganizationMember chỉ được ghi qua Modules\\Organization\\Services\\MembershipSyncService.'
        );
    }
}
