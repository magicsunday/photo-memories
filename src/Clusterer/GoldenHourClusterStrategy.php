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
use MagicSunday\Memories\Clusterer\Service\ClusterBuildHelperTrait;
use MagicSunday\Memories\Clusterer\Service\ClusterLocationMetadataTrait;
use MagicSunday\Memories\Clusterer\Service\ClusterQualityAggregator;
use MagicSunday\Memories\Clusterer\Service\ContextualClusterBridgeTrait;
use MagicSunday\Memories\Clusterer\Service\LocalTimeHelper;
use MagicSunday\Memories\Clusterer\Service\MediaFilterTrait;
use MagicSunday\Memories\Clusterer\Service\ProgressAwareClusterTrait;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Utility\LocationHelper;

use function assert;
use function in_array;
use function is_array;

/**
 * Heuristic "Golden Hour" clusters around morning/evening hours.
 */
final readonly class GoldenHourClusterStrategy implements ClusterStrategyInterface, ProgressAwareClusterStrategyInterface
{
    use ContextualClusterBridgeTrait;
    use MediaFilterTrait;
    use ClusterBuildHelperTrait;
    use ClusterLocationMetadataTrait;
    use ProgressAwareClusterTrait;

    private ClusterQualityAggregator $qualityAggregator;

    /**
     * @param list<int> $morningHours inclusive local morning hours considered golden-hour candidates
     * @param list<int> $eveningHours inclusive local evening hours considered golden-hour candidates
     */
    public function __construct(
        private LocalTimeHelper $localTimeHelper,
        private LocationHelper $locationHelper,
        private array $morningHours = [6, 7, 8],
        private array $eveningHours = [18, 19, 20],
        private int $sessionGapSeconds = 90 * 60,
        private int $minItemsPerRun = 5,
        ?ClusterQualityAggregator $qualityAggregator = null,
    ) {
        if ($this->morningHours === [] || $this->eveningHours === []) {
            throw new InvalidArgumentException('Morning and evening hours must not be empty.');
        }

        foreach ([$this->morningHours, $this->eveningHours] as $hours) {
            foreach ($hours as $hour) {
                if ($hour < 0 || $hour > 23) {
                    throw new InvalidArgumentException('Hour values must be integers within 0..23.');
                }
            }
        }

        if ($this->sessionGapSeconds < 1) {
            throw new InvalidArgumentException('sessionGapSeconds must be >= 1.');
        }

        if ($this->minItemsPerRun < 1) {
            throw new InvalidArgumentException('minItemsPerRun must be >= 1.');
        }

        $this->qualityAggregator = $qualityAggregator ?? new ClusterQualityAggregator();
    }

    public function name(): string
    {
        return 'golden_hour';
    }

    /**
     * @param list<Media> $items
     *
     * @return list<ClusterDraft>
     */
    public function cluster(array $items): array
    {
        /** @var list<Media> $cand */
        $cand = $this->filterTimestampedItemsBy(
            $items,
            function (Media $m): bool {
                $bag          = $m->getFeatureBag();
                $isGoldenHour = $bag->solarIsGoldenHour();

                if ($isGoldenHour !== null) {
                    return $isGoldenHour;
                }

                $local = $this->localTimeHelper->resolve($m);
                assert($local instanceof DateTimeImmutable);
                $h = (int) $local->format('G');

                return in_array($h, $this->morningHours, true)
                    || in_array($h, $this->eveningHours, true);
            }
        );

        $eligibleRuns = $this->groupTimestampedRuns($cand, $this->sessionGapSeconds, $this->minItemsPerRun);

        /** @var list<ClusterDraft> $out */
        $out = [];

        foreach ($eligibleRuns as $run) {
            $centroid  = $this->computeCentroid($run);
            $time      = $this->computeTimeRange($run);
            $sceneTags = $this->collectSceneTagsMatchingKeywords($run, ['sunset', 'sunrise', 'dawn', 'dusk', 'golden']);

            $params = [
                'time_range' => $time,
            ];

            if ($sceneTags !== []) {
                $params['scene_tags'] = $sceneTags;
            }

            $tagMetadata = $this->collectDominantTags($run);
            $keywords    = $tagMetadata['keywords'] ?? null;

            if (is_array($keywords) && $keywords !== []) {
                $params['keywords'] = $keywords;
            }

            $qualityParams = $this->qualityAggregator->buildParams($run);

            foreach ($qualityParams as $qualityKey => $qualityValue) {
                if ($qualityValue !== null) {
                    $params[$qualityKey] = $qualityValue;
                }
            }

            $peopleParams = $this->buildPeopleParams($run);
            $params       = [...$params, ...$peopleParams];

            $params = $this->appendLocationMetadata($run, $params);

            $out[] = new ClusterDraft(
                algorithm: 'golden_hour',
                params: $params,
                centroid: ['lat' => $centroid['lat'], 'lon' => $centroid['lon']],
                members: $this->toMemberIds($run)
            );
        }

        return $out;
    }

    /**
     * @param list<Media>                                       $items
     * @param callable(int $done, int $max, string $stage):void $update
     *
     * @return list<ClusterDraft>
     */
    public function clusterWithProgress(array $items, Context $ctx, callable $update): array
    {
        return $this->runWithDefaultProgress(
            $items,
            $ctx,
            $update,
            fn (array $payload, Context $context): array => $this->draft($payload, $context)
        );
    }
}
