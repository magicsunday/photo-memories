<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract;

use MagicSunday\Memories\Entity\Media;

/**
 * Finds media near a given perceptual hash.
 */
interface PerceptualHashCandidateLookupInterface
{
    /** @return list<array{media: Media, distance: int}> */
    public function findNearestByPhash(string $phashHex, int $maxHamming, int $limit = 20): array;
}
