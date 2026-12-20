<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings;

use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use JsonException;
use UnexpectedValueException;
use Vaslv\LaravelSettings\Models\Setting;

/**
 * Not final, so `Settings::shouldReceive()` and `Settings::spy()` can mock it.
 */
class SettingsManager
{
    private const UNTRACKED_RECHECK_SECONDS = 60;

    private CacheRepository $cache;

    private SettingCaster $caster;

    private ConfigRepository $config;

    private Encrypter $encrypter;

    private ?bool $tracksEncryptionPerRow = null;

    private ?int $untrackedSince = null;

    public function __construct(
        CacheManager $cache,
        ConfigRepository $config,
        SettingCaster $caster,
        Encrypter $encrypter
    ) {
        $this->cache = $cache->store();
        $this->config = $config;
        $this->caster = $caster;
        $this->encrypter = $encrypter;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->castMany($this->allRaw());
    }

    /**
     * The key is scoped by connection, database and table. A flat key is shared by
     * every tenant in an application that swaps connections, or swaps the database
     * behind one connection, while pointing at a single cache store: whoever primes
     * it first serves their settings to everyone else.
     */
    public function cacheKey(): string
    {
        $base = $this->configString('settings.cache.key', 'settings');
        $connection = $this->configString('database.default', 'default');
        $table = $this->configString('settings.table', 'settings');

        return implode(':', [$base, $connection, $this->databaseName($connection), $table]);
    }

    public function castValue(string $type, ?string $value, bool $encrypted = false): mixed
    {
        $rawValue = $this->decryptIfNeeded($value, $encrypted);

        // A NULL column means "no value", whatever the declared type says. Handing it
        // to a cast would turn it into '' for strings, false for booleans and 0 for
        // numbers, so null could never survive a round trip.
        if ($rawValue === null) {
            return null;
        }

        if (! $this->caster->has($type)) {
            return $rawValue;
        }

        return $this->caster->resolve($type)->get($rawValue);
    }

    public function clearCache(): void
    {
        // Deliberately not guarded by settings.cache.enabled: a write that happens
        // while caching is off must still evict whatever an earlier enabled run
        // left behind, otherwise re-enabling the cache resurrects a stale snapshot.
        $this->cache->forget($this->cacheKey());

        // The manager is a singleton, so a positive schema probe is memoised for the
        // life of the process. Drop it here too, so a rollback in the same process is
        // seen.
        $this->tracksEncryptionPerRow = null;
        $this->untrackedSince = null;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->allRaw();

        if (! array_key_exists($key, $settings)) {
            return $default;
        }

        return $this->castRow($key, $settings[$key]);
    }

    /** @return array<string, mixed> */
    public function group(string $group): array
    {
        $settings = $this->allRaw();
        $filtered = array_filter($settings, fn (array $item): bool => $item['group'] === $group);

        return $this->castMany($filtered);
    }

    /** @return array<int, string> */
    public function groups(): array
    {
        $settings = $this->allRaw();
        $groups = array_map(fn (array $item): ?string => $item['group'], $settings);
        $named = array_filter($groups, fn (?string $group): bool => $group !== null && $group !== '');

        return array_values(array_unique($named));
    }

    public function has(string $key): bool
    {
        $settings = $this->allRaw();

        return array_key_exists($key, $settings);
    }

    public function set(string $key, mixed $value, SettingType|string|null $type = null): void
    {
        $setting = Setting::query()->where('key', $key)->first();

        $type = $type instanceof SettingType ? $type->value : $type;
        $type = $type ?? $setting->type ?? $this->inferType($value);
        $group = $setting->group ?? $this->inferGroup($key);

        $plainValue = $this->toRawValue($type, $value);
        $encrypted = $this->shouldEncrypt($plainValue);

        $attributes = [
            'group' => $group,
            'type' => $type,
            'value' => $encrypted ? $this->encrypter->encrypt($plainValue, false) : $plainValue,
        ];

        // Skip the marker on an installation that has not run the migration yet, so
        // upgrading without migrating keeps working instead of hitting an unknown
        // column. Such an installation stays on the old global-flag behaviour.
        if ($this->tracksEncryptionPerRow()) {
            $attributes['encrypted'] = $encrypted;
        }

        Setting::query()->updateOrCreate(['key' => $key], $attributes);
    }

    /**
     * Whether the table carries the per-row encryption marker. False on an install
     * that has upgraded the package but not yet run the migration; every encryption
     * decision then falls back to the global config flag, as it did before.
     *
     * A positive answer is memoised for good, a negative one for a minute. A
     * long-lived worker that booted before the migration would otherwise keep writing
     * ciphertext without the marker, and every other process would then hand that
     * ciphertext back as the value.
     */
    public function tracksEncryptionPerRow(): bool
    {
        if ($this->tracksEncryptionPerRow === true) {
            return true;
        }

        if ($this->untrackedSince !== null && Carbon::now()->getTimestamp() - $this->untrackedSince < self::UNTRACKED_RECHECK_SECONDS) {
            return false;
        }

        $model = new Setting;

        $tracks = $model->getConnection()
            ->getSchemaBuilder()
            ->hasColumn($model->getTable(), 'encrypted');

        if ($tracks) {
            $this->tracksEncryptionPerRow = true;
            $this->untrackedSince = null;
        } else {
            $this->untrackedSince = Carbon::now()->getTimestamp();
        }

        return $tracks;
    }

    /** @return array<string, array{group: string|null, type: string, encrypted: bool, value: string|null}> */
    private function allRaw(): array
    {
        if (! $this->isCacheEnabled()) {
            return $this->loadAllRaw();
        }

        $ttl = $this->config->get('settings.cache.ttl', 3600);

        // Coerced like a plain (int) cast, so env() values and null keep working.
        if ($ttl !== null && ! is_scalar($ttl)) {
            throw new InvalidArgumentException('Configuration value for key [settings.cache.ttl] must be a number.');
        }

        $ttl = (int) $ttl;

        return $this->cache->remember($this->cacheKey(), $ttl, function (): array {
            return $this->loadAllRaw();
        });
    }

    /**
     * @param  array<string, array{group: string|null, type: string, encrypted: bool, value: string|null}>  $settings
     * @return array<string, mixed>
     */
    private function castMany(array $settings): array
    {
        $values = [];

        foreach ($settings as $key => $item) {
            $values[$key] = $this->castRow($key, $item);
        }

        return $values;
    }

    /**
     * The failure keeps its class, so code that catches DecryptException,
     * JsonException or UnexpectedValueException still does, but the message names the setting: otherwise one
     * unreadable row in all() or group() gives no hint which one it is.
     *
     * @param  array{group: string|null, type: string, encrypted: bool, value: string|null}  $item
     */
    private function castRow(string $key, array $item): mixed
    {
        try {
            return $this->castValue($item['type'], $item['value'], $item['encrypted']);
        } catch (DecryptException|JsonException|UnexpectedValueException $e) {
            throw new ($e::class)("Setting [{$key}] cannot be read: {$e->getMessage()}", (int) $e->getCode(), $e);
        }
    }

    /**
     * Decryption is driven by the per-row marker, never by the current config flag.
     * Toggling settings.encryption.enabled therefore only changes how NEW writes are
     * stored; rows already on disk keep being read the way they were written.
     */
    /**
     * Coerced like a plain (string) cast, so env() values that resolve to null or a
     * number keep working; only arrays and objects, which never made sense, throw.
     */
    private function configString(string $key, string $default): string
    {
        $value = $this->config->get($key, $default);

        if ($value !== null && ! is_scalar($value)) {
            throw new InvalidArgumentException("Configuration value for key [{$key}] must be a string.");
        }

        return (string) $value;
    }

    /**
     * The database and the server it lives on, hashed. A file name alone is shared by
     * SQLite tenants in sibling directories, and a database name alone by tenants on
     * different servers behind one connection name.
     */
    private function databaseName(string $connection): string
    {
        $config = $this->config->get("database.connections.{$connection}");
        $config = is_array($config) ? $config : [];

        $identity = json_encode([
            $config['host'] ?? null,
            $config['port'] ?? null,
            $config['database'] ?? null,
        ], JSON_THROW_ON_ERROR);

        return substr(sha1($identity), 0, 16);
    }

    private function decryptIfNeeded(?string $value, bool $encrypted): ?string
    {
        if (! $encrypted || $value === null || $value === '') {
            return $value;
        }

        $plain = $this->encrypter->decrypt($value, false);

        if (! is_string($plain)) {
            throw new DecryptException('The decrypted payload is not a string.');
        }

        return $plain;
    }

    private function inferGroup(string $key): ?string
    {
        if (! str_contains($key, '.')) {
            return null;
        }

        $segments = explode('.', $key);

        return Arr::first($segments);
    }

    private function inferType(mixed $value): string
    {
        return match (true) {
            is_bool($value) => SettingType::BOOLEAN->value,
            is_int($value) => SettingType::INTEGER->value,
            is_float($value) => SettingType::FLOAT->value,
            is_array($value), is_object($value) => SettingType::JSON->value,
            default => SettingType::STRING->value,
        };
    }

    private function isCacheEnabled(): bool
    {
        return (bool) $this->config->get('settings.cache.enabled', true);
    }

    private function isEncryptionEnabled(): bool
    {
        return (bool) $this->config->get('settings.encryption.enabled', false);
    }

    /** @return array<string, array{group: string|null, type: string, encrypted: bool, value: string|null}> */
    private function loadAllRaw(): array
    {
        $perRow = $this->tracksEncryptionPerRow();

        $columns = $perRow
            ? ['key', 'group', 'type', 'encrypted', 'value']
            : ['key', 'group', 'type', 'value'];

        $rows = [];

        foreach (Setting::query()->get($columns) as $setting) {
            $rows[$setting->key] = [
                'group' => $setting->group,
                'type' => $setting->type,
                // Without the marker column the global switch is the only signal there
                // is, which is exactly how this installation behaves before upgrading.
                'encrypted' => $perRow
                    ? (bool) $setting->encrypted
                    : $this->isEncryptionEnabled(),
                'value' => $setting->value,
            ];
        }

        return $rows;
    }

    private function shouldEncrypt(?string $plainValue): bool
    {
        return $this->isEncryptionEnabled() && $plainValue !== null && $plainValue !== '';
    }

    /**
     * Unknown types are rejected here rather than quietly stringified. A typo in a
     * type name used to turn a bool or an array into a lossy string with no signal.
     * Reads stay permissive so rows already carrying an unknown type remain readable.
     */
    private function toRawValue(string $type, mixed $value): ?string
    {
        if (! $this->caster->has($type)) {
            throw new InvalidArgumentException("Unknown setting type: {$type}");
        }

        return $this->caster->resolve($type)->set($value);
    }
}
