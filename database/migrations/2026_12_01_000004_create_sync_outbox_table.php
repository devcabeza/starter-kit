<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_outbox', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->ulid('entity_id');
            $table->string('operation', 16);
            $table->unsignedBigInteger('base_version');
            $table->json('payload');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('created_at');

            $table->index(['user_id', 'created_at'], 'sync_outbox_user_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_outbox');
    }
};
