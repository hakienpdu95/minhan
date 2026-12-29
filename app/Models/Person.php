<?php

namespace App\Models;

use App\Observers\PersonObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[ObservedBy(PersonObserver::class)]
class Person extends Model
{
    use HasUuids;

    protected $table = 'persons';

    protected $fillable = [
        'user_id',
        'full_name',
        'avatar_url',
        'is_independent',
    ];

    protected function casts(): array
    {
        return [
            'is_independent' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function identifiers(): HasMany
    {
        return $this->hasMany(PersonIdentifier::class);
    }

    public function laborProfiles(): HasMany
    {
        return $this->hasMany(LaborProfile::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function activeMembership(): ?Membership
    {
        return $this->memberships()
            ->activeNow()
            ->latest('effective_from')
            ->first();
    }

    public function activeMemberships(): Collection
    {
        return $this->memberships()
            ->activeNow()
            ->get();
    }
}
