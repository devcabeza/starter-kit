<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\Syncable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base Eloquent model for Syncable modules using ULID primary keys
 * and automatic outbox recording on the mobile runtime.
 */
abstract class SyncableModel extends Model
{
    use HasUlids;
    use Syncable;
}
