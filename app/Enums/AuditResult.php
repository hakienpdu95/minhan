<?php

namespace App\Enums;

enum AuditResult: string
{
    case Allowed = 'ALLOWED';
    case Denied = 'DENIED';
    case Failed = 'FAILED';
}
