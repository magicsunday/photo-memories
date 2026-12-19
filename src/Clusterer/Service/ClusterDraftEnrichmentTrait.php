<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Clusterer\Service;

use MagicSunday\Memories\Entity\Media;

/**
 * Shared member selection, draft metadata, and location enrichment for cluster strategies.
 */
trait ClusterDraftEnrichmentTrait
{
    use ClusterBuildHelperTrait;
    use ClusterLocationMetadataTrait;
    use MediaFilterTrait;

    /**
     * Adds the shared metadata for holiday and video stories in their output order.
     *
     * @param list<Media>          $members
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function enrichEventDraftParams(array $members, array $params, ClusterQualityAggregator $quality): array
    {
        $tags = $this->collectDominantTags($members);

        if ($tags !== []) {
            $params = [...$params, ...$tags];
        }

        foreach ($quality->buildParams($members) as $key => $value) {
            if ($value !== null) {
                $params[$key] = $value;
            }
        }

        $params = [...$params, ...$this->buildPeopleParams($members)];

        return $this->appendLocationMetadata($members, $params);
    }
}
