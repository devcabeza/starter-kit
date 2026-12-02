<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

test('make:module scaffolds hexagonal syncable module and registers web route', function (): void {
    $indexPath = base_path('routes/web/index.php');
    $originalIndex = File::get($indexPath);

    try {
        $this->artisan('make:module', [
            'name' => 'TempWidget',
            '--syncable' => true,
            '--no-interaction' => true,
        ])->assertSuccessful();

        expect(File::exists(base_path('app/Domain/TempWidget/Models/TempWidget.php')))->toBeTrue()
            ->and(File::exists(base_path('app/Ports/Out/Persistence/TempWidgetRepositoryInterface.php')))->toBeTrue()
            ->and(File::exists(base_path('app/Application/TempWidget/DTOs/CreateTempWidgetDTO.php')))->toBeTrue()
            ->and(File::exists(base_path('app/Application/TempWidget/Actions/CreateTempWidgetAction.php')))->toBeTrue()
            ->and(File::exists(base_path('app/Infrastructure/Persistence/Eloquent/Models/EloquentTempWidget.php')))->toBeTrue()
            ->and(File::exists(base_path('app/Infrastructure/Persistence/Eloquent/Repositories/EloquentTempWidgetRepository.php')))->toBeTrue()
            ->and(File::exists(base_path('app/Livewire/TempWidget/TempWidgetIndex.php')))->toBeTrue()
            ->and(File::exists(base_path('resources/views/livewire/temp-widget/temp-widget-index.blade.php')))->toBeTrue()
            ->and(File::exists(base_path('routes/web/temp-widgets.php')))->toBeTrue()
            ->and(File::exists(base_path('tests/Feature/TempWidget/TempWidgetTest.php')))->toBeTrue()
            ->and(File::get($indexPath))->toContain("require __DIR__.'/temp-widgets.php';");
    } finally {
        File::put($indexPath, $originalIndex);
        File::deleteDirectory(base_path('app/Domain/TempWidget'));
        File::deleteDirectory(base_path('app/Application/TempWidget'));
        File::deleteDirectory(base_path('app/Livewire/TempWidget'));
        File::deleteDirectory(base_path('resources/views/livewire/temp-widget'));
        File::deleteDirectory(base_path('tests/Feature/TempWidget'));
        File::delete([
            base_path('app/Ports/Out/Persistence/TempWidgetRepositoryInterface.php'),
            base_path('app/Infrastructure/Persistence/Eloquent/Models/EloquentTempWidget.php'),
            base_path('app/Infrastructure/Persistence/Eloquent/Repositories/EloquentTempWidgetRepository.php'),
            base_path('routes/web/temp-widgets.php'),
            ...File::glob(base_path('database/migrations/*_create_temp_widgets_table.php')),
        ]);
    }
});
