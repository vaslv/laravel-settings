<?php

declare(strict_types=1);

namespace Vaslv\LaravelSettings\Casts;

/**
 * Base for text-like types (HtmlCast, MarkdownCast). A subclass that overrides get()
 * must override set() to match, or a write and a read stop round-tripping.
 */
class StringCast extends AbstractCast
{
    public function get(string $value): ?string
    {
        return $value;
    }

    /**
     * Strings, numbers and Stringable objects are stored as text. Booleans, arrays and
     * other objects are rejected: their string forms ('', '1', "Array") lose the value.
     */
    public function set(mixed $value): ?string
    {
        return $this->stringOrNull($value);
    }
}
