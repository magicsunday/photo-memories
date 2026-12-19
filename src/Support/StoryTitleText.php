<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Support;

use function implode;
use function is_string;
use function trim;

/**
 * Formats shared title fragments and selects a preferred place from draft metadata.
 */
final class StoryTitleText
{
    private function __construct()
    {
    }

    /**
     * @param array<string, int|float|string|bool|array<mixed>|null> $params
     */
    public static function resolvePrimaryLocationLabel(array $params): string
    {
        $candidates = [
            $params['place_city'] ?? null,
            $params['place'] ?? null,
            $params['primaryStaypointCity'] ?? null,
            $params['place_region'] ?? null,
            $params['primaryStaypointRegion'] ?? null,
            $params['place_country'] ?? null,
            $params['primaryStaypointCountry'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            if (!is_string($candidate)) {
                continue;
            }

            $trimmed = trim($candidate);

            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return '';
    }

    /**
     * @param list<string> $parts
     */
    public static function joinParts(array $parts, string $separator = ' • '): string
    {
        $filtered = [];

        foreach ($parts as $part) {
            $trimmed = trim($part);

            if ($trimmed !== '') {
                $filtered[] = $trimmed;
            }
        }

        return implode($separator, $filtered);
    }
}
