<?php

namespace App\Providers;

use App\Application\Auth\Support\MagicLinkTokenHasher;
use App\Application\Billing\Actions\SyncEntitlementFromPolarAction;
use App\Domain\Sync\Enums\SyncCategory;
use App\Domain\Sync\Enums\SyncConflictPolicy;
use App\Domain\Sync\Models\SyncEntityDefinition;
use App\Infrastructure\Auth\HttpRemoteAuthClient;
use App\Infrastructure\Auth\SessionRemoteAuthTokenStore;
use App\Infrastructure\Messaging\MagicLinkNotifier;
use App\Infrastructure\Persistence\Eloquent\EloquentSyncPullApplier;
use App\Infrastructure\Persistence\Eloquent\Repositories\EloquentEntitlementRepository;
use App\Infrastructure\Persistence\Eloquent\Repositories\EloquentMagicLinkTokenRepository;
use App\Infrastructure\Persistence\Eloquent\Repositories\EloquentSyncConflictLogRepository;
use App\Infrastructure\Persistence\Eloquent\Repositories\EloquentSyncCursorRepository;
use App\Infrastructure\Persistence\Eloquent\Repositories\EloquentSyncOutboxRepository;
use App\Infrastructure\Persistence\Eloquent\Repositories\EloquentSyncRecordStore;
use App\Infrastructure\Persistence\Eloquent\Repositories\EloquentUserRepository;
use App\Infrastructure\Persistence\Eloquent\SyncTransactionManager;
use App\Infrastructure\Runtime\NativeConnectivityChecker;
use App\Infrastructure\Runtime\NativeDeviceIdentity;
use App\Infrastructure\Runtime\NativeRuntimeEnvironment;
use App\Infrastructure\Sync\HttpRemoteSyncTransport;
use App\Infrastructure\Sync\InMemorySyncEntityRegistry;
use App\Mail\SendrixTransport;
use App\Ports\Out\Auth\RemoteAuthClientInterface;
use App\Ports\Out\Auth\RemoteAuthTokenStoreInterface;
use App\Ports\Out\Billing\EntitlementRepositoryInterface;
use App\Ports\Out\Messaging\MagicLinkNotifierInterface;
use App\Ports\Out\Persistence\MagicLinkTokenRepositoryInterface;
use App\Ports\Out\Persistence\UserRepositoryInterface;
use App\Ports\Out\Runtime\ConnectivityCheckerInterface;
use App\Ports\Out\Runtime\DeviceIdentityInterface;
use App\Ports\Out\Runtime\RuntimeEnvironmentInterface;
use App\Ports\Out\Sync\RemoteSyncTransportInterface;
use App\Ports\Out\Sync\SyncConflictLogRepositoryInterface;
use App\Ports\Out\Sync\SyncCursorRepositoryInterface;
use App\Ports\Out\Sync\SyncEntityRegistryInterface;
use App\Ports\Out\Sync\SyncOutboxRepositoryInterface;
use App\Ports\Out\Sync\SyncPullApplierInterface;
use App\Ports\Out\Sync\SyncRecordStoreInterface;
use App\Ports\Out\Sync\SyncTransactionManagerInterface;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            UserRepositoryInterface::class,
            EloquentUserRepository::class,
        );

        $this->app->bind(
            MagicLinkTokenRepositoryInterface::class,
            EloquentMagicLinkTokenRepository::class,
        );

        $this->app->bind(
            MagicLinkNotifierInterface::class,
            MagicLinkNotifier::class,
        );

        $this->app->singleton(
            MagicLinkTokenHasher::class,
            fn (): MagicLinkTokenHasher => new MagicLinkTokenHasher(
                (string) config('app.key'),
            ),
        );

        $this->app->bind(
            SyncRecordStoreInterface::class,
            EloquentSyncRecordStore::class,
        );

        $this->app->bind(
            SyncConflictLogRepositoryInterface::class,
            EloquentSyncConflictLogRepository::class,
        );

        $this->app->bind(
            SyncTransactionManagerInterface::class,
            SyncTransactionManager::class,
        );

        $this->app->singleton(
            SyncEntityRegistryInterface::class,
            InMemorySyncEntityRegistry::class,
        );

        $this->app->bind(
            ConnectivityCheckerInterface::class,
            NativeConnectivityChecker::class,
        );

        $this->app->bind(
            DeviceIdentityInterface::class,
            NativeDeviceIdentity::class,
        );

        $this->app->bind(
            EntitlementRepositoryInterface::class,
            EloquentEntitlementRepository::class,
        );

        $this->app->bind(
            SyncOutboxRepositoryInterface::class,
            EloquentSyncOutboxRepository::class,
        );

        $this->app->bind(
            SyncCursorRepositoryInterface::class,
            EloquentSyncCursorRepository::class,
        );

        $this->app->bind(
            SyncPullApplierInterface::class,
            EloquentSyncPullApplier::class,
        );

        $this->app->bind(
            RemoteSyncTransportInterface::class,
            fn (): RemoteSyncTransportInterface => new HttpRemoteSyncTransport(
                (string) config('services.sync.base_url', config('app.url', 'http://localhost')),
            ),
        );

        $this->app->bind(
            RuntimeEnvironmentInterface::class,
            NativeRuntimeEnvironment::class,
        );

        $this->app->bind(
            RemoteAuthClientInterface::class,
            fn (): RemoteAuthClientInterface => new HttpRemoteAuthClient(
                (string) config('services.sync.base_url', config('app.url', 'http://localhost')),
            ),
        );

        $this->app->bind(
            RemoteAuthTokenStoreInterface::class,
            SessionRemoteAuthTokenStore::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureMailTransport();
        $this->configureSyncEntities();
    }

    protected function configureSyncEntities(): void
    {
        $registry = $this->app->make(SyncEntityRegistryInterface::class);
        $registry->register(new SyncEntityDefinition(
            entityType: SyncEntitlementFromPolarAction::SYNC_ENTITY_TYPE,
            category: SyncCategory::Syncable,
            conflictPolicy: SyncConflictPolicy::ServerWins,
        ));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(
            ! $this->app->isProduction(),
        );

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure rate limiting for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: (string) $request->ip());
        });
    }

    /**
     * Register the Sendrix mail transport.
     */
    protected function configureMailTransport(): void
    {
        Mail::extend('sendrix', function () {
            return new SendrixTransport(
                key: (string) config('services.sendrix.key', config('services.sendrix.api_key', '')),
                baseUrl: (string) config('services.sendrix.base_url', 'https://sendrix.alejandrocabeza.dev'),
            );
        });
    }
}
