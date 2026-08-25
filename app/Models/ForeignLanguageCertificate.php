<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ForeignLanguageCertificate extends Model
{
    use HasUuids;

    protected $table = 'foreign_language_certificates';

    protected $fillable = [
        'code',
        'language',
        'certificate_name',
        'minimum_requirement',
        'issuing_authority',
        'is_active',
    ];
}