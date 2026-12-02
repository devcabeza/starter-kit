<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Sync\Enums\SyncCategory;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

final class MakeModuleCommand extends Command
{
    protected $signature = 'make:module
        {name : The PascalCase module name (e.g. Note, Invoice)}
        {--syncable : Syncable between mobile SQLite and server Postgres (default)}
        {--local : Device-only local module}
        {--online-only : Network-required module}
        {--force : Overwrite existing files}';

    protected $description = 'Scaffold a hexagonal module (Domain, Application, Ports, Infrastructure, Livewire, Migration, and Pest test)';

    public function handle(Filesystem $files): int
    {
        $nameArg = $this->argument('name');
        $rawName = is_string($nameArg) ? trim($nameArg) : '';
        $studly = Str::studly(Str::singular($rawName));

        if ($studly === '' || ! preg_match('/^[A-Z][A-Za-z0-9]*$/', $studly)) {
            $this->components->error('Module name must be a valid PascalCase identifier (e.g. Note, Invoice).');

            return self::FAILURE;
        }

        $category = $this->resolveCategory();
        $table = Str::snake(Str::pluralStudly($studly));
        $kebab = Str::kebab($studly);
        $routePlural = Str::kebab(Str::pluralStudly($studly));

        $filesToCreate = $this->buildFileMap($studly, $table, $kebab, $routePlural, $category);

        foreach (array_keys($filesToCreate) as $relativePath) {
            $fullPath = base_path($relativePath);
            if ($files->exists($fullPath) && ! (bool) $this->option('force')) {
                $this->components->error("File already exists: {$relativePath}. Use --force to overwrite.");

                return self::FAILURE;
            }
        }

        foreach ($filesToCreate as $relativePath => $contents) {
            $fullPath = base_path($relativePath);
            $files->ensureDirectoryExists(dirname($fullPath));
            $files->put($fullPath, $contents);
            $this->components->info("Created {$relativePath}");
        }

        $this->appendWebRouteRequire($files, $routePlural);

        $this->newLine();
        $this->components->info("Module [{$studly}] scaffolded as [{$category->value}].");
        $this->line('Register the bindings in app/Providers/AppServiceProvider.php:');
        $this->newLine();
        $this->line("  \$this->app->bind(\\App\\Ports\\Out\\Persistence\\{$studly}RepositoryInterface::class, \\App\\Infrastructure\\Persistence\\Eloquent\\Repositories\\Eloquent{$studly}Repository::class);");

        if ($category === SyncCategory::Syncable) {
            $this->newLine();
            $this->line('And inside AppServiceProvider::configureSyncEntities():');
            $this->line("  \$registry->register(new \\App\\Domain\\Sync\\Models\\SyncEntityDefinition(entityType: '{$table}', category: \\App\\Domain\\Sync\\Enums\\SyncCategory::Syncable, conflictPolicy: \\App\\Domain\\Sync\\Enums\\SyncConflictPolicy::Lww, modelClass: \\App\\Infrastructure\\Persistence\\Eloquent\\Models\\Eloquent{$studly}::class));");
        }

        return self::SUCCESS;
    }

    private function resolveCategory(): SyncCategory
    {
        if ((bool) $this->option('local')) {
            return SyncCategory::Local;
        }

        if ((bool) $this->option('online-only')) {
            return SyncCategory::OnlineOnly;
        }

        if ((bool) $this->option('syncable') || ! $this->input->isInteractive()) {
            return SyncCategory::Syncable;
        }

        /** @var string $choice */
        $choice = $this->choice(
            'Offline/Sync policy for this module?',
            [
                SyncCategory::Syncable->value,
                SyncCategory::Local->value,
                SyncCategory::OnlineOnly->value,
            ],
            SyncCategory::Syncable->value,
        );

        return SyncCategory::from($choice);
    }

    /**
     * @return array<string, string>
     */
    private function buildFileMap(
        string $studly,
        string $table,
        string $kebab,
        string $routePlural,
        SyncCategory $category,
    ): array {
        $timestamp = date('Y_m_d_His');
        $isSyncable = $category === SyncCategory::Syncable;
        $isOnlineOnly = $category === SyncCategory::OnlineOnly;

        return [
            "app/Domain/{$studly}/Models/{$studly}.php" => $this->domainModelStub($studly),
            "app/Ports/Out/Persistence/{$studly}RepositoryInterface.php" => $this->repositoryPortStub($studly),
            "app/Application/{$studly}/DTOs/Create{$studly}DTO.php" => $this->dtoStub($studly),
            "app/Application/{$studly}/Actions/Create{$studly}Action.php" => $this->actionStub($studly, $table, $isOnlineOnly),
            "app/Infrastructure/Persistence/Eloquent/Models/Eloquent{$studly}.php" => $this->eloquentModelStub($studly, $table, $isSyncable),
            "app/Infrastructure/Persistence/Eloquent/Repositories/Eloquent{$studly}Repository.php" => $this->eloquentRepositoryStub($studly, $isSyncable),
            "database/migrations/{$timestamp}_create_{$table}_table.php" => $this->migrationStub($table, $isSyncable),
            "app/Livewire/{$studly}/{$studly}Index.php" => $this->livewireComponentStub($studly, $kebab, $isOnlineOnly),
            "resources/views/livewire/{$kebab}/{$kebab}-index.blade.php" => $this->livewireViewStub($studly),
            "routes/web/{$routePlural}.php" => $this->routeStub($studly, $routePlural),
            "tests/Feature/{$studly}/{$studly}Test.php" => $this->testStub($studly, $routePlural),
        ];
    }

    private function appendWebRouteRequire(Filesystem $files, string $routePlural): void
    {
        $indexPath = base_path('routes/web/index.php');
        if (! $files->exists($indexPath)) {
            return;
        }

        $requireLine = "require __DIR__.'/{$routePlural}.php';";
        $content = $files->get($indexPath);

        if (str_contains($content, $requireLine)) {
            return;
        }

        $files->put($indexPath, rtrim($content)."\n{$requireLine}\n");
        $this->components->info("Updated routes/web/index.php with {$routePlural}.php");
    }

    private function domainModelStub(string $studly): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Domain\\{$studly}\\Models;

final readonly class {$studly}
{
    public function __construct(
        public string \$id,
        public int|string \$userId,
        public string \$name,
        public int \$syncVersion = 0,
    ) {}
}

PHP;
    }

    private function repositoryPortStub(string $studly): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Ports\Out\Persistence;

use App\Domain\\{$studly}\\Models\\{$studly};

interface {$studly}RepositoryInterface
{
    public function create(int|string \$userId, string \$name): {$studly};

    /**
     * @return list<{$studly}>
     */
    public function listForUser(int|string \$userId): array;
}

PHP;
    }

    private function dtoStub(string $studly): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Application\\{$studly}\\DTOs;

final readonly class Create{$studly}DTO
{
    public function __construct(
        public int|string \$userId,
        public string \$name,
    ) {}
}

PHP;
    }

    private function actionStub(string $studly, string $table, bool $isOnlineOnly): string
    {
        if ($isOnlineOnly) {
            return <<<PHP
<?php

declare(strict_types=1);

namespace App\Application\\{$studly}\\Actions;

use App\Application\\{$studly}\\DTOs\\Create{$studly}DTO;
use App\Domain\\{$studly}\\Models\\{$studly};
use App\Domain\Sync\Exceptions\NetworkRequiredException;
use App\Ports\Out\Persistence\\{$studly}RepositoryInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;

final readonly class Create{$studly}Action
{
    public function __construct(
        private {$studly}RepositoryInterface \$repository,
        private ConnectivityCheckerInterface \$connectivity,
    ) {}

    public function execute(Create{$studly}DTO \$dto): {$studly}
    {
        if (! \$this->connectivity->isOnline()) {
            throw NetworkRequiredException::forOperation('{$table}');
        }

        return \$this->repository->create(\$dto->userId, trim(\$dto->name));
    }
}

PHP;
        }

        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Application\\{$studly}\\Actions;

use App\Application\\{$studly}\\DTOs\\Create{$studly}DTO;
use App\Domain\\{$studly}\\Models\\{$studly};
use App\Ports\Out\Persistence\\{$studly}RepositoryInterface;

final readonly class Create{$studly}Action
{
    public function __construct(
        private {$studly}RepositoryInterface \$repository,
    ) {}

    public function execute(Create{$studly}DTO \$dto): {$studly}
    {
        return \$this->repository->create(\$dto->userId, trim(\$dto->name));
    }
}

PHP;
    }

    private function eloquentModelStub(string $studly, string $table, bool $isSyncable): string
    {
        if ($isSyncable) {
            return <<<PHP
<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Carbon\CarbonImmutable;

/**
 * @property string \$id
 * @property int \$user_id
 * @property string \$name
 * @property int \$sync_version
 * @property CarbonImmutable|null \$deleted_at
 * @property CarbonImmutable|null \$created_at
 * @property CarbonImmutable|null \$updated_at
 */
final class Eloquent{$studly} extends SyncableModel
{
    protected \$table = '{$table}';

    protected \$fillable = [
        'user_id',
        'name',
        'sync_version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sync_version' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}

PHP;
        }

        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string \$id
 * @property int \$user_id
 * @property string \$name
 * @property CarbonImmutable|null \$created_at
 * @property CarbonImmutable|null \$updated_at
 */
final class Eloquent{$studly} extends Model
{
    use HasUlids;

    protected \$table = '{$table}';

    protected \$fillable = [
        'user_id',
        'name',
    ];
}

PHP;
    }

    private function eloquentRepositoryStub(string $studly, bool $isSyncable): string
    {
        $syncVersionAttr = $isSyncable ? "'sync_version' => 0,\n" : '';
        $syncVersionMap = $isSyncable ? 'syncVersion: $model->sync_version,' : 'syncVersion: 0,';

        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Repositories;

use App\Domain\\{$studly}\\Models\\{$studly};
use App\Infrastructure\Persistence\Eloquent\Models\Eloquent{$studly};
use App\Ports\Out\Persistence\\{$studly}RepositoryInterface;

final class Eloquent{$studly}Repository implements {$studly}RepositoryInterface
{
    public function create(int|string \$userId, string \$name): {$studly}
    {
        \$model = Eloquent{$studly}::query()->create([
            'user_id' => \$userId,
            'name' => \$name,
            {$syncVersionAttr}        ]);

        return \$this->toDomain(\$model);
    }

    public function listForUser(int|string \$userId): array
    {
        return array_values(
            Eloquent{$studly}::query()
                ->where('user_id', \$userId)
                ->latest()
                ->get()
                ->map(fn (Eloquent{$studly} \$model): {$studly} => \$this->toDomain(\$model))
                ->all(),
        );
    }

    private function toDomain(Eloquent{$studly} \$model): {$studly}
    {
        return new {$studly}(
            id: \$model->id,
            userId: \$model->user_id,
            name: \$model->name,
            {$syncVersionMap}
        );
    }
}

PHP;
    }

    private function migrationStub(string $table, bool $isSyncable): string
    {
        $syncColumns = $isSyncable
            ? "            \$table->unsignedBigInteger('sync_version')->default(0);\n            \$table->timestamp('deleted_at')->nullable();\n"
            : '';

        return <<<PHP
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{$table}', function (Blueprint \$table): void {
            \$table->ulid('id')->primary();
            \$table->foreignId('user_id')->constrained()->cascadeOnDelete();
            \$table->string('name');
{$syncColumns}            \$table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$table}');
    }
};

PHP;
    }

    private function livewireComponentStub(string $studly, string $kebab, bool $isOnlineOnly): string
    {
        $networkCatch = $isOnlineOnly
            ? "\n        try {\n            \$createAction->execute(new Create{$studly}DTO(\n                userId: \$user->id,\n                name: \$this->name,\n            ));\n        } catch (\\App\\Domain\\Sync\\Exceptions\\NetworkRequiredException) {\n            \$this->addError('name', 'Necesitas conexión a internet para continuar.');\n\n            return;\n        }\n"
            : "\n        \$createAction->execute(new Create{$studly}DTO(\n            userId: \$user->id,\n            name: \$this->name,\n        ));\n";

        return <<<PHP
<?php

declare(strict_types=1);

namespace App\Livewire\\{$studly};

use App\Application\\{$studly}\\Actions\\Create{$studly}Action;
use App\Application\\{$studly}\\DTOs\\Create{$studly}DTO;
use App\Ports\Out\Persistence\\{$studly}RepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('layouts.app')]
class {$studly}Index extends Component
{
    #[Validate('required|string|max:255')]
    public string \$name = '';

    public function save(Create{$studly}Action \$createAction): void
    {
        \$this->validate();

        \$user = Auth::user();
        if (\$user === null) {
            return;
        }
{$networkCatch}
        \$this->reset('name');
    }

    public function render({$studly}RepositoryInterface \$repository): View
    {
        \$user = Auth::user();

        return view('livewire.{$kebab}.{$kebab}-index', [
            'items' => \$user !== null ? \$repository->listForUser(\$user->id) : [],
        ]);
    }
}

PHP;
    }

    private function livewireViewStub(string $studly): string
    {
        return <<<BLADE
<div class="mx-auto max-w-2xl space-y-6 p-6 pt-safe pb-safe">
    <x-card title="{$studly}">
        <form wire:submit="save" class="space-y-4">
            <x-input
                wire:model="name"
                label="Nombre"
                placeholder="Nuevo registro"
                :error="\$errors->first('name')"
            />

            <x-button type="submit" variant="primary">
                Guardar
            </x-button>
        </form>
    </x-card>

    <div class="space-y-2">
        @foreach (\$items as \$item)
            <x-card wire:key="item-{{ \$item->id }}">
                <p class="text-sm text-zinc-100">{{ \$item->name }}</p>
            </x-card>
        @endforeach
    </div>
</div>

BLADE;
    }

    private function routeStub(string $studly, string $routePlural): string
    {
        return <<<PHP
<?php

use App\Http\Middleware\EnsureOfflineSessionValid;
use App\Livewire\\{$studly}\\{$studly}Index;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureOfflineSessionValid::class])->group(function (): void {
    Route::get('/{$routePlural}', {$studly}Index::class)->name('{$routePlural}.index');
});

PHP;
    }

    private function testStub(string $studly, string $routePlural): string
    {
        return <<<PHP
<?php

declare(strict_types=1);

use App\Livewire\\{$studly}\\{$studly}Index;
use App\Models\User;
use Livewire\Livewire;

test('{$routePlural} page requires authentication', function (): void {
    \$this->get('/{$routePlural}')->assertRedirect(route('login'));
});

test('authenticated user can create a {$routePlural} item', function (): void {
    \$user = User::factory()->create();
    \$this->actingAs(\$user);

    Livewire::test({$studly}Index::class)
        ->set('name', 'Sample Item')
        ->call('save')
        ->assertHasNoErrors();
});

PHP;
    }
}
