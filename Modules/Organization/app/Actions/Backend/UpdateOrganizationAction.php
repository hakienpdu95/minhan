<?php

namespace Modules\Organization\Actions\Backend;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Organization\Data\Requests\UpdateOrganizationData;
use Modules\Organization\Events\OrganizationUpdated;
use Modules\Organization\Models\Organization;

class UpdateOrganizationAction
{
    use AsAction;

    public function handle(Organization $organization, UpdateOrganizationData $data): Organization
    {
        return DB::transaction(function () use ($organization, $data) {
            $organization->update([
                'name'          => $data->name,
                'slug'          => $data->slug ?? $organization->slug,
                'status'        => $data->status->value,
                'org_type'      => $data->org_type?->value,
                'parent_id'     => $data->parent_id,
                'tax_code'      => $data->tax_code,
                'phone'         => $data->phone,
                'email'         => $data->email,
                'website'       => $data->website,
                'industry_sector_id' => $data->industry_sector_id,
                'industrial_zone_id' => $data->industrial_zone_id,
                'ownership_type_id'  => $data->ownership_type_id,
                'description'   => sanitize_rich_text($data->description),
                'logo_path'     => $data->logo_path,
                'province_code' => $data->province_code,
                'ward_code'     => $data->ward_code,
                'full_address'  => $data->full_address,
                'address'       => $data->address,
                'city'          => $data->city,
                'country'       => $data->country,
                'postal_code'   => $data->postal_code,
            ]);

            event(new OrganizationUpdated($organization));

            return $organization;
        });
    }
}
