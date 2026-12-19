<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract;

use MagicSunday\Memories\Entity\Cluster;

/**
 * Read port for the latest clusters shown in a feed.
 */
interface RecentClusterLookupInterface
{
    /** @return list<Cluster> */
    public function findLatest(int $limit): array;
}
