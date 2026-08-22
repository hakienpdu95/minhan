<?php

namespace Modules\Evidence\Models;

use App\Models\Person;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Evidence\Enums\EvidenceSourceCategory;

class EvidenceSource extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'source_category',
        'provider_org_id',
        'provider_person_id',
        'external_reference_id',
    ];

    protected function casts(): array
    {
        return [
            'source_category' => EvidenceSourceCategory::class,
        ];
    }

    public function providerOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'provider_org_id');
    }

    public function providerPerson(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'provider_person_id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }
}
