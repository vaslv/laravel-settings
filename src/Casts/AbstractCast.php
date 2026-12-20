<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Casts;

use InvalidArgumentException;
use Stringable;
use UnexpectedValueException;

abstract class AbstractCast implements SettingCast
{
    /**
     * A stored value the type cannot read means the row was edited outside the
     * package or written with another type; reading it as 0 or false would hide that.
     */
    protected function invalidRead(string $type, string $value): UnexpectedValueException
    {
        $shown = strlen($value) > 40 ? substr($value, 0, 40).'…' : $value;

        return new UnexpectedValueException("The stored value [{$shown}] is not a valid {$type}.");
    }

    /**
     * A write the type cannot represent is rejected rather than coerced: storing
     * 'abc' as 0 or an array as "Array" loses the value with no signal.
     */
    protected function invalidWrite(string $type, mixed $value): InvalidArgumentException
    {
        return new InvalidArgumentException(
            "A {$type} setting cannot store a value of type ".get_debug_type($value).'.'
        );
    }

    /**
     * Kept for casts written against 1.x; it coerces like a plain (string) cast. New
     * casts should use stringOrNull(), which rejects values that lose information.
     */
    protected function normalizeNull(mixed $value): ?string
    {
        return $value === null ? null : $this->stringOrNull($value);
    }

    protected function stringOrNull(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_string($value) => $value,
            is_int($value), is_float($value), $value instanceof Stringable => (string) $value,
            default => throw $this->invalidWrite('string', $value),
        };
    }
}
