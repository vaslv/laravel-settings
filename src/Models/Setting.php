<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Models;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;
use Vaslv\LaravelSettings\SettingsManager;

/**
 * @property int $id
 * @property string $key
 * @property string|null $group
 * @property string $type
 * @property bool $encrypted
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * Bulk queries (`Setting::query()->update()`, `delete()`, `insert()`) fire no model
 * events, so they leave the settings cache stale: call Settings::clearCache() after.
 */
final class Setting extends Model
{
    /** @var array<string, string> */
    protected $casts = [
        'encrypted' => 'boolean',
    ];

    protected $fillable = [
        'key',
        'group',
        'type',
        'encrypted',
        'value',
    ];

    /**
     * An encrypted row's value is ciphertext; leaving it out keeps it from being
     * logged or sent to a client by toArray() or toJson(). Read it with getValue().
     * The marker is read from the raw attributes, so hiding it does not expose the
     * value; when it was not selected, the global flag decides, as getValue() does.
     *
     * @return array<string, mixed>
     */
    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();

        if ($this->holdsCiphertext()) {
            unset($attributes['value']);
        }

        return $attributes;
    }

    /**
     * On PostgreSQL the timestamps are `timestamptz`, which reads a value without an
     * offset in the session time zone rather than the application one. Sending the
     * offset stores the same instant whatever the session zone is. Other drivers keep
     * the grammar default: MariaDB rejects an offset and MySQL would shift DATETIME.
     */
    public function getDateFormat(): string
    {
        if ($this->dateFormat === null && $this->getConnection()->getDriverName() === 'pgsql') {
            return 'Y-m-d H:i:sP';
        }

        return parent::getDateFormat();
    }

    public function getTable(): string
    {
        $table = Config::get('settings.table', 'settings');

        if ($table !== null && ! is_scalar($table)) {
            throw new InvalidArgumentException('Configuration value for key [settings.table] must be a string.');
        }

        return (string) $table;
    }

    /**
     * @throws BindingResolutionException
     */
    public function getValue(): mixed
    {
        /** @var SettingsManager $manager */
        $manager = App::make(SettingsManager::class);

        $encrypted = $this->holdsCiphertext();

        $value = $this->attributes['value'] ?? null;

        if ($value !== null && ! is_string($value)) {
            throw new UnexpectedValueException("Setting [{$this->key}] has a non-string value column.");
        }

        return $manager->castValue($this->type, $value, $encrypted);
    }

    /**
     * A `timestamptz` value comes back with the session offset. Move it into the
     * application zone so reads look the way they did with naive columns; the instant
     * is the same either way.
     *
     * @param  mixed  $value
     * @return Carbon
     */
    protected function asDateTime($value)
    {
        $zone = Config::get('app.timezone', date_default_timezone_get());

        if ($zone !== null && ! is_scalar($zone)) {
            throw new InvalidArgumentException('Configuration value for key [app.timezone] must be a string.');
        }

        return parent::asDateTime($value)->setTimezone((string) $zone);
    }

    protected static function booted(): void
    {
        self::saved(fn (self $setting) => $setting->clearSettingsCache());
        self::deleted(fn (self $setting) => $setting->clearSettingsCache());
    }

    private function clearSettingsCache(): void
    {
        /** @var SettingsManager $manager */
        $manager = App::make(SettingsManager::class);

        // Inside a transaction the write is not visible to other connections yet, so
        // evicting the key now lets a concurrent reader repopulate it with pre-commit
        // state that then survives the whole TTL. afterCommit() defers until the
        // outermost commit, and runs immediately when there is no transaction.
        try {
            $this->getConnection()->afterCommit(fn () => $manager->clearCache());
        } catch (RuntimeException) {
            $manager->clearCache();
        }
    }

    /**
     * On a table without the marker column, or a query that did not select it, fall
     * back to the global flag the way the package behaved before per-row tracking.
     */
    private function holdsCiphertext(): bool
    {
        return array_key_exists('encrypted', $this->attributes)
            ? (bool) $this->attributes['encrypted']
            : (bool) Config::get('settings.encryption.enabled', false);
    }
}
