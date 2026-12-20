<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Casts;

interface SettingCast
{
    /**
     * Receives the stored string, already decrypted. The manager never passes null:
     * a NULL column reads as null without reaching the cast. Throw when the string is
     * not a valid value of the type rather than guessing one.
     */
    public function get(string $value): mixed;

    /**
     * Null is a valid return: the value column is nullable, so a cast is allowed to
     * say "no value" rather than being forced to invent an empty string.
     */
    public function set(mixed $value): ?string;
}
