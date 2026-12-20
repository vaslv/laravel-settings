<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Models;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use RuntimeException;
use Vaslv\LaravelSettings\SettingsManager;

/**
 * @property int $id
 * @property string $key
 * @property string|null $group
 * @property string $type
 * @property bool $encrypted
 * @property string|null $value
 */
final class Setting extends Model
{
    // Property form, not the casts() method: the method was added in Laravel 11 and
    // this package still supports Laravel 10.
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
        return (string) Config::get('settings.table', 'settings');
    }

    /**
     * @throws BindingResolutionException
     */
    public function getValue(): mixed
    {
        /** @var SettingsManager $manager */
        $manager = App::make(SettingsManager::class);

        // On a table without the marker column, fall back to the global flag the way
        // the package behaved before per-row tracking existed.
        $encrypted = array_key_exists('encrypted', $this->attributes)
            ? (bool) $this->attributes['encrypted']
            : (bool) Config::get('settings.encryption.enabled', false);

        return $manager->castValue($this->type, $this->attributes['value'] ?? null, $encrypted);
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
        return parent::asDateTime($value)->setTimezone((string) Config::get('app.timezone', date_default_timezone_get()));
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

    protected static function booted(): void
    {
        self::saved(fn (self $setting) => $setting->clearSettingsCache());
        self::deleted(fn (self $setting) => $setting->clearSettingsCache());
    }
}
