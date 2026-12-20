<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Casts;

final class BooleanCast extends AbstractCast
{
    public function get(string $value): bool
    {
        $bool = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return is_bool($bool) ? $bool : throw $this->invalidRead('boolean', $value);
    }

    /**
     * The same filter get() reads with, so a write and a read of the same input agree:
     * true, 1, "1", "true", "on", "yes" are true; false, 0, "0", "false", "off", "no"
     * and "" are false. Anything else is rejected instead of being stored as false.
     */
    public function set(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $bool = is_bool($value) || is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : null;

        if (! is_bool($bool)) {
            throw $this->invalidWrite('boolean', $value);
        }

        return $bool ? '1' : '0';
    }
}
