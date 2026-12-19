<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Service\Clusterer;

use MagicSunday\Memories\Clusterer\ClusterDraft;
use MagicSunday\Memories\Clusterer\Service\ClusterBuildHelperTrait;
use MagicSunday\Memories\Clusterer\Service\ClusterLocationMetadataTrait;
use MagicSunday\Memories\Clusterer\Service\ClusterQualityAggregator;
use MagicSunday\Memories\Entity\Media;

/**
 * Builds the common draft metadata for calendar windows after each strategy has selected its members.
 *
 * @internal
 */
trait CalendarClusterDraftTrait
{
    use ClusterBuildHelperTrait;
    use ClusterLocationMetadataTrait;

    /**
     * @param list<Media>                                            $members
     * @param array<string, int|float|string|bool|array<mixed>|null> $params
     * @param array{lat: float, lon: float}                          $centroid
     */
    private function buildCalendarDraft(
        array $members,
        array $params,
        array $centroid,
        ClusterQualityAggregator $quality,
    ): ClusterDraft {
        $tags = $this->collectDominantTags($members);

        if ($tags !== []) {
            $params = [...$params, ...$tags];
        }

        $params = $this->appendLocationMetadata($members, $params);

        foreach ($quality->buildParams($members) as $key => $value) {
            if ($value !== null) {
                $params[$key] = $value;
            }
        }

        return new ClusterDraft(
            algorithm: $this->name(),
            params: [...$params, ...$this->buildPeopleParams($members)],
            centroid: $centroid,
            members: $this->toMemberIds($members),
        );
    }
}
