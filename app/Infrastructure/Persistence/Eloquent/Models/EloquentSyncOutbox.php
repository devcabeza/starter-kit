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
 * @property string $entity_id
 * @property string $operation
 * @property int $base_version
 * @property array<string, mixed> $payload
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable $created_at
 */
final class EloquentSyncOutbox extends Model
{
    use HasUlids;

    protected $table = 'sync_outbox';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'entity_type',
        'entity_id',
        'operation',
        'base_version',
        'payload',
        'attempts',
        'last_error',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_version' => 'integer',
            'payload' => 'array',
            'attempts' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
