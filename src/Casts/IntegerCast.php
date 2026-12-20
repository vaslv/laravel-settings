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

        // 2^63 is not an int: (float) PHP_INT_MAX rounds up to it, so compare against
        // the float bounds directly, or (int) would wrap it to PHP_INT_MIN.
        if (is_float($value) && floor($value) === $value && $value >= -9.2233720368547758E+18 && $value < 9.2233720368547758E+18) {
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
