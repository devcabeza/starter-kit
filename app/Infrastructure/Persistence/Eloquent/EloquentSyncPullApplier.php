<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use App\Domain\Sync\Models\SyncableRecord;
use App\Domain\Sync\Models\SyncEntityDefinition;
use App\Infrastructure\Persistence\Eloquent\Concerns\Syncable;
use App\Ports\Out\Sync\SyncPullApplierInterface;
use Illuminate\Database\Eloquent\Model;

final class EloquentSyncPullApplier implements SyncPullApplierInterface
{
    public function apply(SyncEntityDefinition $definition, SyncableRecord $record, int|string $userId): void
    {
        $modelClass = $definition->modelClass;

        if ($modelClass === null || ! is_subclass_of($modelClass, Model::class)) {
            return;
        }

        Syncable::withoutSyncing(function () use ($modelClass, $record, $userId): void {
            if ($record->isDeleted()) {
                $modelClass::query()->whereKey($record->entityId)->delete();

                return;
            }

            /** @var Model $model */
            $model = $modelClass::query()->find($record->entityId) ?? new $modelClass;

            $attributes = $record->payload;
            unset($attributes['created_at'], $attributes['updated_at'], $attributes['deleted_at']);

            $attributes['id'] = $record->entityId;
            $attributes['user_id'] = $userId;
            $attributes['sync_version'] = $record->version;

            $model->forceFill($attributes)->save();
        });
    }
}
