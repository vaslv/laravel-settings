<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\ServiceProvider;

final class SettingsServiceProvider extends ServiceProvider
{
    private const TIMESTAMP_PREFIX = '/^\d{4}_\d{2}_\d{2}_\d{6}_/';

    public function boot(): void
    {
        // Each bundled migration is loaded unless the application owns a copy of that
        // file. Loading both copies runs Schema::create() twice ("table already
        // exists"); skipping every bundled file once any one is published used to
        // leave later migrations of the package unrun with no signal. The lookup is
        // deferred until the migrator is resolved, so ordinary requests never glob.
        $this->callAfterResolving('migrator', function (Migrator $migrator): void {
            foreach ($this->unpublishedMigrationPaths() as $path) {
                $migrator->path($path);
            }
        });

        // publishes() is only ever consumed by vendor:publish, so keep the glob and the
        // path bookkeeping out of the hot path for web and queue requests.
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/settings.php' => $this->app->configPath('settings.php'),
        ], 'settings-config');

        $this->publishes($this->migrationPublishes($this->unpublishedMigrationPaths()), 'settings-migrations');
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/settings.php', 'settings');

        $this->app->singleton(SettingCaster::class, function (Application $app): SettingCaster {
            return new SettingCaster($app, Config::array('settings.types', []));
        });
        $this->app->singleton(SettingsManager::class);

        $this->app->alias(SettingsManager::class, 'settings.manager');
    }

    /**
     * Targets get consecutive timestamps from now, so the copies run after whatever
     * the application already has and keep the package's own order.
     *
     * @param  array<int, string>  $migrationPaths
     * @return array<string, string>
     */
    private function migrationPublishes(array $migrationPaths): array
    {
        sort($migrationPaths, SORT_STRING);

        $baseTimestamp = time();
        $publishes = [];

        foreach ($migrationPaths as $index => $migrationPath) {
            $publishes[$migrationPath] = $this->app->databasePath(
                'migrations/'.date('Y_m_d_His', $baseTimestamp + $index).'_'.$this->strippedMigrationName($migrationPath)
            );
        }

        return $publishes;
    }

    /** @return array<int, string> */
    private function packageMigrationPaths(): array
    {
        return glob(__DIR__.'/../database/migrations/*.php') ?: [];
    }

    private function strippedMigrationName(string $path): string
    {
        return (string) preg_replace(self::TIMESTAMP_PREFIX, '', basename($path));
    }

    /**
     * Bundled migrations the application holds no copy of, matched on the
     * timestamp-stripped file name that migrationPublishes() writes.
     *
     * @return array<int, string>
     */
    private function unpublishedMigrationPaths(): array
    {
        $published = array_map(
            fn (string $path): string => $this->strippedMigrationName($path),
            glob($this->app->databasePath('migrations/*.php')) ?: []
        );

        return array_values(array_filter(
            $this->packageMigrationPaths(),
            fn (string $path): bool => ! in_array($this->strippedMigrationName($path), $published, true)
        ));
    }
}
