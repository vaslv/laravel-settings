<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Tests;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Vaslv\LaravelSettings\SettingsManager;
use Vaslv\LaravelSettings\SettingsServiceProvider;

final class SettingsServiceProviderTest extends TestCase
{
    /** @var array<int, string> */
    private array $publishedCopies = [];

    public function test_a_published_migration_replaces_only_its_own_bundled_copy(): void
    {
        // An application that published the first migration before later ones existed
        // must still get the later ones from the package, and must not get the first
        // one twice ("table already exists").
        $this->publishCopy('2030_01_01_000000_create_settings_table.php');

        $loaded = $this->loadedNames();
        $this->assertNotContains('create_settings_table.php', $loaded);
        $this->assertContains('add_encrypted_to_settings_table.php', $loaded);
        $this->assertContains('convert_settings_timestamps_to_timestamptz.php', $loaded);

        // Publishing again offers only what the application does not have yet.
        $this->rebootProvider();
        $offered = array_map(
            fn (string $path): string => $this->stripped($path),
            array_values(ServiceProvider::pathsToPublish(SettingsServiceProvider::class, 'settings-migrations'))
        );
        $this->assertNotContains('create_settings_table.php', $offered);
        $this->assertContains('add_encrypted_to_settings_table.php', $offered);
    }

    public function test_bundled_migrations_are_loaded_when_nothing_is_published(): void
    {
        // TestCase::setUp() runs `migrate` with no published copies present, so the
        // table can only exist if the provider registered the bundled migrations.
        $this->assertTrue(Schema::hasTable('settings'));
        $this->assertTrue(Schema::hasColumn('settings', 'encrypted'));
        $this->assertSame($this->bundledNames(), $this->loadedNames());
    }

    public function test_publish_tags_cover_the_config_and_every_bundled_migration(): void
    {
        $this->rebootProvider();

        $config = ServiceProvider::pathsToPublish(SettingsServiceProvider::class, 'settings-config');
        $this->assertSame([$this->app->configPath('settings.php')], array_values($config));

        $migrations = ServiceProvider::pathsToPublish(SettingsServiceProvider::class, 'settings-migrations');
        $offered = array_map(fn (string $path): string => $this->stripped($path), array_values($migrations));
        sort($offered);
        $this->assertSame($this->bundledNames(), $offered);

        // Consecutive timestamps keep the package's order after the copy.
        $targets = array_map('basename', array_values($migrations));
        $sorted = $targets;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $targets);
        $this->assertCount(count($targets), array_unique(array_map(fn (string $t): string => substr($t, 0, 17), $targets)));
    }

    public function test_the_manager_is_a_singleton_reachable_through_every_entry_point(): void
    {
        $viaClass = $this->app->make(SettingsManager::class);

        $this->assertSame($viaClass, $this->app->make('settings.manager'));
        $this->assertSame($viaClass, setting());
    }

    protected function tearDown(): void
    {
        foreach ($this->publishedCopies as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    /** @return array<int, string> */
    private function bundledNames(): array
    {
        $names = array_map(
            fn (string $path): string => $this->stripped($path),
            glob(__DIR__.'/../database/migrations/*.php') ?: []
        );
        sort($names);

        return $names;
    }

    /**
     * File names the migrator would run, re-resolved so the provider's callback sees
     * the application's migrations directory as it is now.
     *
     * @return array<int, string>
     */
    private function loadedNames(): array
    {
        $this->app->forgetInstance('migrator');

        $names = array_map(
            fn (string $path): string => $this->stripped($path),
            $this->app->make('migrator')->paths()
        );
        sort($names);

        return $names;
    }

    private function publishCopy(string $fileName): void
    {
        $directory = $this->app->databasePath('migrations');
        @mkdir($directory, 0777, true);

        $path = $directory.'/'.$fileName;
        file_put_contents($path, "<?php\n");
        $this->publishedCopies[] = $path;
    }

    private function rebootProvider(): void
    {
        ServiceProvider::$publishes = [];
        ServiceProvider::$publishGroups = [];

        (new SettingsServiceProvider($this->app))->boot();
    }

    private function stripped(string $path): string
    {
        return (string) preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($path));
    }
}
