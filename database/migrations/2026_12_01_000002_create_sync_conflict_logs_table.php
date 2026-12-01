<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_conflict_logs', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->ulid('entity_id');
            $table->string('device_id', 100);
            $table->string('policy', 32);
            $table->unsignedBigInteger('base_version');
            $table->unsignedBigInteger('server_version');
            $table->json('winning_payload');
            $table->json('losing_payload');
            $table->timestamp('resolved_at');

            $table->index(['user_id', 'entity_type', 'entity_id'], 'sync_conflicts_user_entity_idx');
            $table->index(['user_id', 'resolved_at'], 'sync_conflicts_user_resolved_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_conflict_logs');
    }
};
