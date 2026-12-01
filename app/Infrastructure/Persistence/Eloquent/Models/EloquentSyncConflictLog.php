<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $user_id
 * @property string $entity_type
 * @property string $entity_id
 * @property string $device_id
 * @property string $policy
 * @property int $base_version
 * @property int $server_version
 * @property array<string, mixed> $winning_payload
 * @property array<string, mixed> $losing_payload
 * @property CarbonImmutable $resolved_at
 */
final class EloquentSyncConflictLog extends Model
{
    protected $table = 'sync_conflict_logs';

    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'user_id',
        'entity_type',
        'entity_id',
        'device_id',
        'policy',
        'base_version',
        'server_version',
        'winning_payload',
        'losing_payload',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_version' => 'integer',
            'server_version' => 'integer',
            'winning_payload' => 'array',
            'losing_payload' => 'array',
            'resolved_at' => 'immutable_datetime',
        ];
    }
}
