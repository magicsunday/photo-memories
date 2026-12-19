<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Support;

use function array_keys;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Normalises persisted feed overlay IDs and counts for the builder and HTML export.
 */
final class FeedMemberIdNormalizer
{
    private function __construct()
    {
    }

    /**
     * @param array<array-key, mixed>|null $values
     *
     * @return list<int>
     */
    public static function ordered(?array $values): array
    {
        $ids = [];

        foreach ($values ?? [] as $value) {
            $id = self::positiveInt($value);

            if ($id !== null) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    public static function positiveInt(mixed $value): ?int
    {
        if (is_string($value) && is_numeric($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value > 0 ? $value : null;
    }
}
