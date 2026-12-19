<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support;

use function base_convert;
use function max;
use function str_pad;
use function strlen;

/**
 * Independent distance oracle for hexadecimal perceptual image hashes used by tests.
 */
final class PerceptualHashFixture
{
    private function __construct()
    {
    }

    public static function hammingDistance(string $left, string $right): int
    {
        $length = max(strlen($left), strlen($right));
        $left   = str_pad($left, $length, '0');
        $right  = str_pad($right, $length, '0');

        $distance = 0;

        for ($index = 0; $index < $length; ++$index) {
            $leftNibble  = (int) base_convert($left[$index], 16, 10);
            $rightNibble = (int) base_convert($right[$index], 16, 10);
            $distance += self::bitCount($leftNibble ^ $rightNibble);
        }

        return $distance;
    }

    private static function bitCount(int $value): int
    {
        $count = 0;

        while ($value > 0) {
            $count += $value & 1;
            $value >>= 1;
        }

        return $count;
    }
}
