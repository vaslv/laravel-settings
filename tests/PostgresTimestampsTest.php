<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Tests;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Vaslv\LaravelSettings\Facades\Settings;
use Vaslv\LaravelSettings\Models\Setting;

/**
 * Runs against a real PostgreSQL server named by the SETTINGS_TEST_PGSQL_* variables
 * (CI starts one). The session zone of the connection is deliberately different from
 * the application zone, so nothing here can pass by relying on the session default.
 */
final class PostgresTimestampsTest extends TestCase
{
    private const APP_ZONE = 'Europe/Moscow';

    private const SESSION_ZONE = 'America/New_York';

    private string $previousPhpZone;

    public function test_artisan_migrate_converts_an_installation_upgraded_from_an_earlier_release(): void
    {
        $this->legacyTable();
        DB::table('settings')->insert($this->row('site.title', '2026-01-15 12:00:00'));
        DB::table('migrations')->where('migration', 'like', '%convert_settings_timestamps_to_timestamptz')->delete();

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame(['created_at' => 'timestamptz', 'updated_at' => 'timestamptz'], $this->timestampTypes());
        $this->assertSame('2026-01-15 09:00:00', $this->utc('site.title', 'created_at'));
    }

    public function test_fresh_install_creates_timestamptz_columns(): void
    {
        $this->assertSame(['created_at' => 'timestamptz', 'updated_at' => 'timestamptz'], $this->timestampTypes());
    }

    public function test_legacy_columns_are_converted_from_the_application_zone(): void
    {
        $this->legacyTable();
        DB::table('settings')->insert($this->row('site.title', '2026-01-15 12:00:00'));

        $this->conversion()->up();

        $this->assertSame(['created_at' => 'timestamptz', 'updated_at' => 'timestamptz'], $this->timestampTypes());
        // 12:00 in Moscow (UTC+3) is 09:00 UTC, not 12:00 in the session zone.
        $this->assertSame('2026-01-15 09:00:00', $this->utc('site.title', 'created_at'));
        $this->assertSame('2026-01-15 09:00:00', $this->utc('site.title', 'updated_at'));
    }

    public function test_legacy_columns_written_in_utc_are_converted_without_a_shift(): void
    {
        $this->useAppZone('UTC');
        $this->legacyTable();
        DB::table('settings')->insert($this->row('site.title', '2026-01-15 12:00:00'));

        $this->conversion()->up();

        $this->assertSame(['created_at' => 'timestamptz', 'updated_at' => 'timestamptz'], $this->timestampTypes());
        $this->assertSame('2026-01-15 12:00:00', $this->utc('site.title', 'created_at'));
        // SET LOCAL must not leak past the conversion.
        $this->assertSame(self::SESSION_ZONE, DB::selectOne("SELECT current_setting('TimeZone') AS zone")->zone);
    }

    public function test_only_the_naive_column_is_converted_when_one_is_already_timestamptz(): void
    {
        $this->legacyTable();
        DB::statement('ALTER TABLE settings ALTER COLUMN created_at TYPE timestamptz USING created_at AT TIME ZONE \'UTC\'');
        DB::table('settings')->insert([
            ...$this->row('site.title', '2026-01-15 12:00:00'),
            'created_at' => '2026-01-15 12:00:00+00',
        ]);

        $this->conversion()->up();

        $this->assertSame(['created_at' => 'timestamptz', 'updated_at' => 'timestamptz'], $this->timestampTypes());
        $this->assertSame('2026-01-15 12:00:00', $this->utc('site.title', 'created_at'));
        $this->assertSame('2026-01-15 09:00:00', $this->utc('site.title', 'updated_at'));
    }

    public function test_rolling_back_and_migrating_again_works(): void
    {
        $this->artisan('migrate:rollback')->assertSuccessful();
        $this->assertFalse(Schema::hasTable('settings'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame(['created_at' => 'timestamptz', 'updated_at' => 'timestamptz'], $this->timestampTypes());
    }

    public function test_running_the_conversion_again_changes_nothing(): void
    {
        $this->legacyTable();
        DB::table('settings')->insert($this->row('site.title', '2026-01-15 12:00:00'));

        $this->conversion()->up();
        $this->conversion()->up();

        $this->assertSame(['created_at' => 'timestamptz', 'updated_at' => 'timestamptz'], $this->timestampTypes());
        $this->assertSame('2026-01-15 09:00:00', $this->utc('site.title', 'created_at'));
    }

    public function test_settings_store_the_current_instant_whatever_the_session_zone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-01-15 12:00:00', self::APP_ZONE));

        Settings::set('site.title', 'hello');

        $this->assertSame('2026-01-15 09:00:00', $this->utc('site.title', 'created_at'));
        $this->assertSame('2026-01-15 09:00:00', $this->utc('site.title', 'updated_at'));
        $this->assertSame('hello', Settings::get('site.title'));

        // Read back in the application zone, not the session one.
        $createdAt = Setting::query()->where('key', 'site.title')->firstOrFail()->created_at;
        $this->assertSame('2026-01-15 12:00:00 Europe/Moscow', $createdAt?->format('Y-m-d H:i:s e'));
    }

    protected function configureEnvironment($app): void
    {
        parent::configureEnvironment($app);

        $app['config']->set('app.timezone', self::APP_ZONE);
        $app['config']->set('database.default', 'pgsql');
        $app['config']->set('database.connections.pgsql', [
            'driver' => 'pgsql',
            'host' => (string) getenv('SETTINGS_TEST_PGSQL_HOST'),
            'port' => (string) (getenv('SETTINGS_TEST_PGSQL_PORT') ?: '5432'),
            'database' => (string) (getenv('SETTINGS_TEST_PGSQL_DATABASE') ?: 'settings_test'),
            'username' => (string) (getenv('SETTINGS_TEST_PGSQL_USERNAME') ?: 'postgres'),
            'password' => (string) getenv('SETTINGS_TEST_PGSQL_PASSWORD'),
            'charset' => 'utf8',
            'prefix' => '',
            'search_path' => 'public',
            'timezone' => self::SESSION_ZONE,
        ]);
    }

    protected function setUp(): void
    {
        // A missing database fails rather than skips: a skipped suite reads as green
        // while the one driver with real time zone handling goes untested.
        if (getenv('SETTINGS_TEST_PGSQL_HOST') === false) {
            $this->fail('Set SETTINGS_TEST_PGSQL_HOST (or run `make test`) to run the PostgreSQL tests.');
        }

        $this->previousPhpZone = date_default_timezone_get();
        date_default_timezone_set(self::APP_ZONE);

        $this->afterApplicationCreated(function (): void {
            Schema::dropIfExists('settings');
            Schema::dropIfExists('migrations');
        });

        parent::setUp();
    }

    protected function tearDown(): void
    {
        if (isset($this->previousPhpZone)) {
            Schema::dropIfExists('settings');
            Schema::dropIfExists('migrations');
            Carbon::setTestNow();
            date_default_timezone_set($this->previousPhpZone);
        }

        parent::tearDown();
    }

    private function conversion(): Migration
    {
        return require __DIR__.'/../database/migrations/2026_12_20_000000_convert_settings_timestamps_to_timestamptz.php';
    }

    private function legacyTable(): void
    {
        Schema::dropIfExists('settings');

        // The table as the 1.x create migration built it, with $table->timestamps().
        Schema::create('settings', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('key')->unique();
            $table->string('group')->nullable()->index();
            $table->string('type');
            $table->boolean('encrypted')->default(false);
            $table->text('value')->nullable();
            $table->timestamps();
        });

        $this->assertSame(['created_at' => 'timestamp', 'updated_at' => 'timestamp'], $this->timestampTypes());
    }

    /**
     * @return array<string, string>
     */
    private function row(string $key, string $naiveTime): array
    {
        return [
            'key' => $key,
            'group' => 'site',
            'type' => 'string',
            'value' => 'hello',
            'created_at' => $naiveTime,
            'updated_at' => $naiveTime,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function timestampTypes(): array
    {
        $types = [];

        foreach (Schema::getColumns('settings') as $column) {
            if (in_array($column['name'], ['created_at', 'updated_at'], true)) {
                $types[$column['name']] = $column['type_name'];
            }
        }

        ksort($types);

        return $types;
    }

    private function useAppZone(string $zone): void
    {
        $this->app['config']->set('app.timezone', $zone);
        date_default_timezone_set($zone);
    }

    private function utc(string $key, string $column): string
    {
        return (string) DB::table('settings')
            ->where('key', $key)
            ->value(DB::raw("to_char({$column} AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS')"));
    }
}
