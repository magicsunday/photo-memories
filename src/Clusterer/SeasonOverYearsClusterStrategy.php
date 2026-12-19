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
use MagicSunday\Memories\Clusterer\Service\ClusterQualityAggregator;
use MagicSunday\Memories\Clusterer\Service\ContextualClusterBridgeTrait;
use MagicSunday\Memories\Clusterer\Service\MediaFilterTrait;
use MagicSunday\Memories\Clusterer\Service\SeasonGroupingTrait;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Service\Clusterer\CalendarClusterDraftTrait;
use MagicSunday\Memories\Utility\LocationHelper;

use function array_keys;
use function assert;
use function count;
use function usort;

/**
 * Aggregates each season across multiple years into a memory
 * (e.g., "Sommer im Laufe der Jahre").
 */
final readonly class SeasonOverYearsClusterStrategy implements ClusterStrategyInterface, ProgressAwareClusterStrategyInterface
{
    use ContextualClusterBridgeTrait;
    use MediaFilterTrait;
    use CalendarClusterDraftTrait;
    use SeasonGroupingTrait;

    private LocationHelper $locationHelper;

    private ClusterQualityAggregator $qualityAggregator;

    public function __construct(
        LocationHelper $locationHelper,
        private int $minYears = 3,
        // Minimum total members per season bucket across all years considered.
        private int $minItemsPerSeason = 30,
        ?ClusterQualityAggregator $qualityAggregator = null,
    ) {
        if ($this->minYears < 1) {
            throw new InvalidArgumentException('minYears must be >= 1.');
        }

        if ($this->minItemsPerSeason < 1) {
            throw new InvalidArgumentException('minItemsPerSeason must be >= 1.');
        }

        $this->locationHelper    = $locationHelper;
        $this->qualityAggregator = $qualityAggregator ?? new ClusterQualityAggregator();
    }

    public function name(): string
    {
        return 'season_over_years';
    }

    private function resolveSeason(Media $media): string
    {
        $takenAt = $media->getTakenAt();
        assert($takenAt instanceof DateTimeImmutable);

        return $this->resolveSeasonLabel($media, (int) $takenAt->format('n'));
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
            $this->resolveSeason(...),
            $this->buildClustersFromEligibleSeasons(...),
        );
    }

    /**
     * @param array<string, list<Media>> $eligibleSeasons
     *
     * @return list<ClusterDraft>
     */
    private function buildClustersFromEligibleSeasons(array $eligibleSeasons): array
    {
        /** @var list<ClusterDraft> $out */
        $out = [];

        foreach ($eligibleSeasons as $season => $list) {
            /** @var array<int,bool> $years */
            $years = [];

            foreach ($list as $m) {
                $takenAt = $m->getTakenAt();

                if ($takenAt === null) {
                    continue;
                }

                $years[(int) $takenAt->format('Y')] = true;
            }

            if (count($years) < $this->minYears) {
                continue;
            }

            usort($list, static fn (Media $a, Media $b): int => $a->getTakenAt() <=> $b->getTakenAt());
            $centroid = $this->computeCentroid($list);
            $time     = $this->computeTimeRange($list);

            $params = [
                'label'      => $season . ' im Laufe der Jahre',
                'years'      => array_keys($years),
                'time_range' => $time,
            ];

            $out[] = $this->buildCalendarDraft($list, $params, $centroid, $this->qualityAggregator);
        }

        return $out;
    }
}
