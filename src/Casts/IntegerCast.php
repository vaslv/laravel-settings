<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Casts;

final class IntegerCast extends AbstractCast
{
    public function get(string $value): int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($int) ? $int : throw $this->invalidRead('integer', $value);
    }

    /**
     * Accepts an int, or a float or numeric string holding a whole number. Anything
     * else, '' and 1.5 included, is rejected instead of being truncated.
     */
    public function set(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) <= PHP_INT_MAX) {
            return (string) (int) $value;
        }

        if (is_string($value)) {
            $int = filter_var(trim($value), FILTER_VALIDATE_INT);

            if (is_int($int)) {
                return (string) $int;
            }
        }

        throw $this->invalidWrite('integer', $value);
    }
}
