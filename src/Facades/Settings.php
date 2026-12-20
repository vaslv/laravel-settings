<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Facades;

use Illuminate\Support\Facades\Facade;
use Vaslv\LaravelSettings\SettingsManager;
use Vaslv\LaravelSettings\SettingType;

/**
 * @method static array<string, mixed> all()
 * @method static string cacheKey()
 * @method static mixed castValue(string $type, ?string $value, bool $encrypted = false)
 * @method static void clearCache()
 * @method static mixed get(string $key, mixed $default = null)
 * @method static array<string, mixed> group(string $group)
 * @method static array<int, string> groups()
 * @method static bool has(string $key)
 * @method static void set(string $key, mixed $value, SettingType|string|null $type = null)
 * @method static bool tracksEncryptionPerRow()
 *
 * @see SettingsManager
 */
final class Settings extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'settings.manager';
    }
}
