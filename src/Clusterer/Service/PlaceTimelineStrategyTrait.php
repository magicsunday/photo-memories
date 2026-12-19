<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Clusterer\Service;

/**
 * Shares the progress lifecycle, member filtering and location metadata for place timelines.
 */
trait PlaceTimelineStrategyTrait
{
    use DefaultClusterProgressTrait;
    use MediaFilterTrait;
    use ClusterLocationMetadataTrait;
}
