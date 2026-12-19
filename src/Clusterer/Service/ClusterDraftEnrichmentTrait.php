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
 * Shared member selection, draft metadata, and location enrichment for cluster strategies.
 */
trait ClusterDraftEnrichmentTrait
{
    use ClusterBuildHelperTrait;
    use ClusterLocationMetadataTrait;
    use MediaFilterTrait;
}
