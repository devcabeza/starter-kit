<?php

declare(strict_types=1);

namespace App\Domain\Sync\Enums;

enum SyncPushStatus: string
{
    case Applied = 'applied';
    case ConflictResolved = 'conflict_resolved';
    case RejectedServerWins = 'rejected_server_wins';
}
