<?php

declare(strict_types=1);

namespace App\Domain\Sync\Enums;

enum SyncConflictPolicy: string
{
    case Lww = 'lww';
    case ServerWins = 'server_wins';
}
