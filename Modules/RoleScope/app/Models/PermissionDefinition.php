<?php

namespace Modules\RoleScope\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Không tenant-scoped — permission catalog là toàn cục (giống bảng `permissions`
 * của Spatie), không thuộc riêng 1 organization.
 */
class PermissionDefinition extends Model
{
    protected $fillable = [
        'permission_name',
        'resource',
        'action',
        'default_scope',
        'constrained_by_scope',
        'sensitivity',
        'description',
    ];

    protected $casts = [
        'constrained_by_scope' => 'boolean',
    ];

    public function scopeHighSensitivity(Builder $query): Builder
    {
        return $query->where('sensitivity', 'high');
    }

    public function scopeForResource(Builder $query, string $resource): Builder
    {
        return $query->where('resource', $resource);
    }
}
