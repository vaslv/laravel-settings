<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Vaslv\LaravelSettings\Facades\Settings;
use Vaslv\LaravelSettings\SettingsManager;

final class EncryptionUpgradeTest extends TestCase
{
    public function test_a_missing_marker_column_is_not_memoised(): void
    {
        // A long-lived worker that probed the table before `migrate` must see the
        // column once it exists, or it keeps writing ciphertext without the marker.
        $this->recreateLegacyTable();
        $manager = $this->app->make(SettingsManager::class);
        $manager->clearCache();
        $this->assertFalse($manager->tracksEncryptionPerRow());

        $this->runAddEncryptedMigration();

        // The negative answer is reused for a minute, so a table that never gets the
        // column does not cost a schema query on every read.
        $this->assertFalse($manager->tracksEncryptionPerRow());
        $this->travel(61)->seconds();

        $this->assertTrue($manager->tracksEncryptionPerRow());
        $this->app['config']->set('settings.encryption.enabled', true);
        $manager->set('sec.token', 'top-secret', 'string');
        $this->assertSame(['sec.token'], $this->encryptedKeys());
    }

    public function test_the_backfill_claims_ciphertext_even_when_migrate_runs_without_the_flag(): void
    {
        // `migrate` often runs in a deploy step whose environment lacks the flag the
        // application writes with; the marker must follow the data, not that process.
        $this->recreateLegacyTable();
        $this->insertLegacyRow('sec.token', Crypt::encrypt('top-secret', false));

        $this->app['config']->set('settings.encryption.enabled', false);
        $this->runAddEncryptedMigration();

        $this->assertSame(['sec.token'], $this->encryptedKeys());
        $this->assertSame('top-secret', Settings::get('sec.token'));
    }

    public function test_the_backfill_claims_pre_existing_ciphertext_rows(): void
    {
        // Reproduce the pre-upgrade table: no marker column, and rows written while the
        // old global encryption switch was on.
        $this->recreateLegacyTable();
        $this->assertFalse(Schema::hasColumn('settings', 'encrypted'));

        DB::table('settings')->insert([
            'key' => 'sec.token',
            'group' => 'sec',
            'type' => 'string',
            'value' => Crypt::encrypt('top-secret', false),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->app['config']->set('settings.encryption.enabled', true);
        $this->runAddEncryptedMigration();

        $this->assertTrue(Schema::hasColumn('settings', 'encrypted'));
        $this->assertSame(1, (int) DB::table('settings')->where('encrypted', true)->count());
        $this->assertSame('top-secret', Settings::get('sec.token'));
    }

    public function test_the_backfill_leaves_plaintext_null_and_empty_rows_unmarked_when_encryption_is_on(): void
    {
        $this->recreateLegacyTable();
        $this->insertLegacyRow('site.title', 'plain-title');
        $this->insertLegacyRow('site.empty', '');
        $this->insertLegacyRow('site.null', null);
        $this->insertLegacyRow('sec.token', Crypt::encrypt('top-secret', false));

        $this->app['config']->set('settings.encryption.enabled', true);
        $this->runAddEncryptedMigration();

        $this->assertSame(['sec.token'], $this->encryptedKeys());
        $this->assertSame('plain-title', Settings::get('site.title'));
        $this->assertSame('', Settings::get('site.empty'));
        $this->assertNull(Settings::get('site.null'));
    }

    public function test_the_backfill_leaves_plaintext_rows_alone_when_encryption_is_off(): void
    {
        $this->recreateLegacyTable();

        DB::table('settings')->insert([
            'key' => 'site.title',
            'group' => 'site',
            'type' => 'string',
            'value' => 'plain-title',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->app['config']->set('settings.encryption.enabled', false);
        $this->runAddEncryptedMigration();

        $this->assertSame(0, (int) DB::table('settings')->where('encrypted', true)->count());
        $this->assertSame('plain-title', Settings::get('site.title'));
    }

    public function test_the_migration_is_a_no_op_when_the_column_already_exists(): void
    {
        // The column is there from TestCase::setUp(); a second run must not fail with
        // "duplicate column", and rolling back twice must not fail either.
        $this->runAddEncryptedMigration();
        $this->assertTrue(Schema::hasColumn('settings', 'encrypted'));

        $migration = require __DIR__.'/../database/migrations/2026_08_17_000000_add_encrypted_to_settings_table.php';
        $migration->down();
        $migration->down();
        $this->assertFalse(Schema::hasColumn('settings', 'encrypted'));

        // A published create migration dated after this one runs later on a fresh
        // database; until then there is no table to alter.
        Schema::drop('settings');
        $migration->up();
        $migration->down();
        $this->assertFalse(Schema::hasTable('settings'));
    }

    /** @return array<int, string> */
    private function encryptedKeys(): array
    {
        return DB::table('settings')->where('encrypted', true)->orderBy('key')->pluck('key')->all();
    }

    private function insertLegacyRow(string $key, ?string $value): void
    {
        DB::table('settings')->insert([
            'key' => $key,
            'group' => explode('.', $key)[0],
            'type' => 'string',
            'value' => $value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Rebuild the table as it looked before the marker column existed.
     */
    private function recreateLegacyTable(): void
    {
        Schema::dropIfExists('settings');

        Schema::create('settings', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('key')->unique();
            $table->string('group')->nullable()->index();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    private function runAddEncryptedMigration(): void
    {
        $migration = require __DIR__.'/../database/migrations/2026_08_17_000000_add_encrypted_to_settings_table.php';
        $migration->up();
    }
}
