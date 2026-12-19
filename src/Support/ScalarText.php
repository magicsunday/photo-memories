<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Support;

use Stringable;

use function is_float;
use function is_int;
use function is_string;
use function trim;

/**
 * Normalizes string-like values without coercing booleans, arrays, or opaque objects.
 */
final class ScalarText
{
    private function __construct()
    {
    }

    public static function trimOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
        } elseif ($value instanceof Stringable) {
            $trimmed = trim((string) $value);
        } elseif (is_int($value) || is_float($value)) {
            $trimmed = trim((string) $value);
        } else {
            return null;
        }

        return $trimmed === '' ? null : $trimmed;
    }
}
