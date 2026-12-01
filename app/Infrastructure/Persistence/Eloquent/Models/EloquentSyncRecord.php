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
 * @property int $version
 * @property array<string, mixed> $payload
 * @property string|null $last_modified_by_device_id
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class EloquentSyncRecord extends Model
{
    use HasUlids;

    protected $table = 'sync_records';

    protected $fillable = [
        'user_id',
        'entity_type',
        'entity_id',
        'version',
        'payload',
        'last_modified_by_device_id',
        'deleted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'payload' => 'array',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
