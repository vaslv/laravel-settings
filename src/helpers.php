<?php

declare(strict_types=1);

use Illuminate\Support\Facades\App;
use Vaslv\LaravelSettings\SettingsManager;
use Vaslv\LaravelSettings\SettingType;

if (! function_exists('setting')) {
    /**
     * No arguments: the manager. A key: its value. A key and a value: stores the
     * value and returns it.
     *
     * @return ($key is null ? SettingsManager : mixed)
     */
    function setting(?string $key = null, mixed $value = null, SettingType|string|null $type = null): mixed
    {
        /** @var SettingsManager $manager */
        $manager = App::make(SettingsManager::class);

        if (func_num_args() === 0) {
            return $manager;
        }

        if ($key === null) {
            throw new InvalidArgumentException('setting() requires a key when called with arguments.');
        }

        if (func_num_args() === 1) {
            return $manager->get($key);
        }

        $manager->set($key, $value, $type);

        return $value;
    }
}
