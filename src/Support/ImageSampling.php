<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Support;

use function array_map;
use function array_values;
use function is_file;
use function sort;

use const SORT_STRING;

/**
 * Shared source selection and pixel conversion without a dependency on the decoder or media entity.
 */
final class ImageSampling
{
    private function __construct()
    {
    }

    /**
     * Prefer the first thumbnail by string path, falling back to the original.
     *
     * @param array<int|string, string>|null $thumbnails
     */
    public static function resolveSource(?array $thumbnails, string $original): ?string
    {
        if ($thumbnails !== null && $thumbnails !== []) {
            $paths = array_values($thumbnails);
            sort($paths, SORT_STRING);
            $path = $paths[0];

            if (is_file($path)) {
                return $path;
            }
        }

        return is_file($original) ? $original : null;
    }

    /**
     * Select a temporary video poster or a still image, without taking ownership of either path.
     *
     * @param callable(string): (string|null) $createPoster
     * @param callable(): (string|null)       $preferredStill
     *
     * @return array{sourcePath: string, posterPath: string|null}|null
     */
    public static function selectInput(
        string $filepath,
        bool $usePoster,
        callable $createPoster,
        callable $preferredStill,
    ): ?array {
        if ($usePoster) {
            $poster = $createPoster($filepath);

            return $poster === null ? null : ['sourcePath' => $poster, 'posterPath' => $poster];
        }

        return ['sourcePath' => $preferredStill() ?? $filepath, 'posterPath' => null];
    }

    /**
     * @param array<int, array<int, array{0: float, 1: float, 2: float}>> $rgbMatrix
     *
     * @return array<int, array<int, float>>
     */
    public static function lumaMatrixFromRgb(array $rgbMatrix): array
    {
        return array_map(
            static fn (array $row): array => array_map(
                static function (array $pixel): float {
                    [$r, $g, $b] = $pixel;

                    return 0.299 * $r + 0.587 * $g + 0.114 * $b;
                },
                $row,
            ),
            $rgbMatrix,
        );
    }
}
