<?php

declare(strict_types=1);

namespace App\Domain\Sync\Enums;

enum SyncCategory: string
{
    case Local = 'local';
    case Syncable = 'syncable';
    case OnlineOnly = 'online_only';
}
