<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Support;

use function function_exists;
use function is_string;
use function mb_strimwidth;
use function preg_replace;
use function strlen;
use function substr;
use function trim;

/**
 * Formats the shared progress label used by geocoding commands.
 */
final class LocationProgressText
{
    private function __construct()
    {
    }

    public static function format(string $displayName, ?string $city): string
    {
        return self::formatProgressLabel(self::resolveProgressLabel($displayName, $city));
    }

    private static function formatProgressLabel(string $label): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($label));

        if (!is_string($normalized) || $normalized === '') {
            $normalized = $label;
        }

        if (function_exists('mb_strimwidth')) {
            return mb_strimwidth($normalized, 0, 70, '…', 'UTF-8');
        }

        return strlen($normalized) > 70
            ? substr($normalized, 0, 69) . '…'
            : $normalized;
    }

    private static function resolveProgressLabel(string $displayName, ?string $city): string
    {
        $displayName = trim($displayName);

        if ($displayName !== '') {
            return $displayName;
        }

        if (is_string($city)) {
            $city = trim($city);

            if ($city !== '') {
                return $city;
            }
        }

        return 'Unbenannter Ort';
    }
}
