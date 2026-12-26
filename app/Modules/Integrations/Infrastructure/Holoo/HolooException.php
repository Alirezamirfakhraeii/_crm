<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Infrastructure\Holoo;

use RuntimeException;

final class HolooException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?int $httpStatus = null)
    {
        parent::__construct($reason.($httpStatus === null ? '' : ' (HTTP '.$httpStatus.')'));
    }
}
