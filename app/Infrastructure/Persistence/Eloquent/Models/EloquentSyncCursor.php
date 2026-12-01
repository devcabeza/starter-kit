<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $user_id
 * @property string $entity_type
 * @property int $last_version
 * @property CarbonImmutable|null $last_synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class EloquentSyncCursor extends Model
{
    use HasUlids;

    protected $table = 'sync_cursors';

    protected $fillable = [
        'user_id',
        'entity_type',
        'last_version',
        'last_synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_version' => 'integer',
            'last_synced_at' => 'immutable_datetime',
        ];
    }
}
