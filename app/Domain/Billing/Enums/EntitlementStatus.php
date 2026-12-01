<?php

declare(strict_types=1);

namespace App\Domain\Billing\Enums;

enum EntitlementStatus: string
{
    case Active = 'active';
    case Canceled = 'canceled';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
