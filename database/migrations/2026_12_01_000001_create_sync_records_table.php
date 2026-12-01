<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_records', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->ulid('entity_id');
            $table->unsignedBigInteger('version');
            $table->json('payload');
            $table->string('last_modified_by_device_id', 100)->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'entity_type', 'entity_id'], 'sync_records_user_entity_unique');
            $table->index(['user_id', 'entity_type', 'version'], 'sync_records_user_type_version_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_records');
    }
};
