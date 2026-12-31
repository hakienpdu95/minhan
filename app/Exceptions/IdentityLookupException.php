<?php

namespace App\Exceptions;

use DomainException;

/** Tra số định danh không dùng được kết quả. Thông báo không chứa số, không nói hồ sơ đang ở đâu. */
class IdentityLookupException extends DomainException {}
