<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract\Indexing;

use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Entity\MediaDuplicate;

/**
 * Records the perceptual distance of a duplicate pair.
 */
interface DuplicateDistanceRecorderInterface
{
    public function recordDistance(Media $first, Media $second, int $distance): MediaDuplicate;
}
