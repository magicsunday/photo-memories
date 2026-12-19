<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Clusterer;

use DateTimeImmutable;
use InvalidArgumentException;
use MagicSunday\Memories\Clusterer\Contract\ProgressAwareClusterStrategyInterface;
use MagicSunday\Memories\Clusterer\Service\ClusterDraftEnrichmentTrait;
use MagicSunday\Memories\Clusterer\Service\ClusterQualityAggregator;
use MagicSunday\Memories\Clusterer\Service\ContextualClusterBridgeTrait;
use MagicSunday\Memories\Clusterer\Service\SeasonGroupingTrait;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Utility\LocationHelper;

use function assert;
use function explode;

/**
 * Groups media by meteorological seasons per year (DE).
 * Winter is Dec–Feb (December assigned to next year).
 */
final readonly class SeasonClusterStrategy implements ClusterStrategyInterface, ProgressAwareClusterStrategyInterface
{
    use ContextualClusterBridgeTrait;
    use ClusterDraftEnrichmentTrait;
    use SeasonGroupingTrait;

    private ClusterQualityAggregator $qualityAggregator;

    private LocationHelper $locationHelper;

    public function __construct(
        LocationHelper $locationHelper,
        // Minimum members per (season, year) bucket.
        private int $minItemsPerSeason = 20,
        ?ClusterQualityAggregator $qualityAggregator = null,
    ) {
        if ($this->minItemsPerSeason < 1) {
            throw new InvalidArgumentException('minItemsPerSeason must be >= 1.');
        }

        $this->locationHelper    = $locationHelper;
        $this->qualityAggregator = $qualityAggregator ?? new ClusterQualityAggregator();
    }

    public function name(): string
    {
        return 'season';
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function resolveSeasonAndYear(Media $media): array
    {
        $takenAt = $media->getTakenAt();
        assert($takenAt instanceof DateTimeImmutable);

        $month  = (int) $takenAt->format('n');
        $year   = (int) $takenAt->format('Y');
        $season = $this->resolveSeasonLabel($media, $month);

        if ($season === 'Winter' && $month === 12) {
            ++$year;
        }

        return [$season, $year];
    }

    private function seasonBucketKey(Media $media): string
    {
        [$season, $year] = $this->resolveSeasonAndYear($media);

        return $year . ':' . $season;
    }

    /**
     * @param list<Media>                                            $items
     * @param callable(int $done, int $max, string $stage):void|null $update
     *
     * @return list<ClusterDraft>
     */
    private function clusterSeasons(array $items, ?Context $ctx, ?callable $update): array
    {
        return $this->groupSeasonDrafts(
            $items,
            $ctx,
            $update,
            $this->minItemsPerSeason,
            $this->seasonBucketKey(...),
            $this->buildClustersFromGroups(...),
        );
    }

    /**
     * @param array<string, list<Media>> $eligibleGroups
     *
     * @return list<ClusterDraft>
     */
    private function buildClustersFromGroups(array $eligibleGroups): array
    {
        /** @var list<ClusterDraft> $out */
        $out = [];

        foreach ($eligibleGroups as $key => $members) {
            [$yearStr, $season] = explode(':', $key, 2);
            $yearInt            = (int) $yearStr;

            $centroid = $this->computeCentroid($members);
            $time     = $this->computeTimeRange($members);

            $params = [
                'label'      => $season,
                'year'       => $yearInt,
                'time_range' => $time,
            ];

            $qualityParams = $this->qualityAggregator->buildParams($members);

            foreach ($qualityParams as $qualityKey => $qualityValue) {
                if ($qualityValue !== null) {
                    $params[$qualityKey] = $qualityValue;
                }
            }

            $tags = $this->collectDominantTags($members);

            if ($tags !== []) {
                $params = [...$params, ...$tags];
            }

            $params = $this->appendLocationMetadata($members, $params);

            $peopleParams = $this->buildPeopleParams($members);
            $params       = [...$params, ...$peopleParams];

            $out[] = new ClusterDraft(
                algorithm: $this->name(),
                params: $params,
                centroid: ['lat' => $centroid['lat'], 'lon' => $centroid['lon']],
                members: $this->toMemberIds($members)
            );
        }

        return $out;
    }
}
