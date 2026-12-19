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
 * Read port for looking up media used by cluster member processing.
 */
interface MemberMediaLookupInterface
{
    /**
     * @param list<int> $ids
     *
     * @return list<Media>
     */
    public function findByIds(array $ids, bool $onlyVideos = false): array;
}
