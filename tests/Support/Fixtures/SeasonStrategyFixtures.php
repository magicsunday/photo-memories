<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use MagicSunday\Memories\Clusterer\ClusterDraft;
use MagicSunday\Memories\Clusterer\Context;
use MagicSunday\Memories\Clusterer\Contract\ProgressAwareClusterStrategyInterface;
use MagicSunday\Memories\Entity\Media;

use function array_filter;
use function array_values;
use function str_starts_with;

/** Provides shared data and progress expectations for the two season strategies. */
trait SeasonStrategyFixtures
{
    /** @param list<Media> $items */
    private function assertSeasonGroupingProgress(ProgressAwareClusterStrategyInterface $strategy, array $items): void
    {
        $updates = [];
        $strategy->clusterWithProgress($items, Context::fromScope($items), static function (int $done, int $max, string $stage) use (&$updates): void {
            $updates[] = ['done' => $done, 'max' => $max, 'stage' => $stage];
        });

        self::assertNotEmpty($updates);

        $groupingUpdates = array_values(array_filter(
            $updates,
            static fn (array $update): bool => str_starts_with($update['stage'], 'Gruppiere'),
        ));

        self::assertNotEmpty($groupingUpdates);
        self::assertGreaterThan(0, $groupingUpdates[0]['done']);
        self::assertGreaterThan($groupingUpdates[0]['done'], $groupingUpdates[0]['max']);

        $finalUpdate = array_last($updates);
        self::assertTrue(str_starts_with($finalUpdate['stage'], 'Abgeschlossen'));
        self::assertSame($finalUpdate['max'], $finalUpdate['done']);
    }

    /**
     * @param list<array{label: string, score: float}> $sceneTags
     * @param list<string>                             $keywords
     */
    private function assignTags(Media $media, array $sceneTags, array $keywords): void
    {
        $media->setSceneTags($sceneTags);
        $media->setKeywords($keywords);
    }

    /**
     * @param list<ClusterDraft> $clusters
     *
     * @return list<array{algorithm: string, params: array<string, int|float|string|bool|array<mixed>|null>, centroid: array{lat: float, lon: float}, members: list<int>}>
     */
    private function normaliseClusters(array $clusters): array
    {
        return array_map(
            static fn (ClusterDraft $cluster): array => [
                'algorithm' => $cluster->getAlgorithm(),
                'params'    => $cluster->getParams(),
                'centroid'  => $cluster->getCentroid(),
                'members'   => $cluster->getMembers(),
            ],
            $clusters,
        );
    }
}
