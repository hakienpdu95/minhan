<?php

namespace App\Foundation\Exceptions;

use RuntimeException;

class ReadOnlyModelException extends RuntimeException
{
    public function __construct(string $message = 'Model này chỉ được ghi thông qua service đồng bộ chỉ định.')
    {
        parent::__construct($message);
    }
}
