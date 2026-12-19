<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Clusterer\Service;

use MagicSunday\Memories\Clusterer\ClusterDraft;
use MagicSunday\Memories\Clusterer\Context;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Utility\CalendarFeatureHelper;

use function count;
use function intdiv;
use function max;
use function mb_strtolower;
use function sprintf;

/**
 * Groups timestamped media by calendar season and reports the shared seasonal progress steps.
 */
trait SeasonGroupingTrait
{
    use ProgressAwareClusterTrait;

    private const int PROGRESS_SEGMENTS = 25;

    /**
     * @param list<Media> $items
     *
     * @return list<ClusterDraft>
     */
    public function cluster(array $items): array
    {
        return $this->clusterSeasons($items, null, null);
    }

    /**
     * @param list<Media>                                       $items
     * @param callable(int $done, int $max, string $stage):void $update
     *
     * @return list<ClusterDraft>
     */
    public function clusterWithProgress(array $items, Context $ctx, callable $update): array
    {
        return $this->clusterSeasons($items, $ctx, $update);
    }

    private function resolveSeasonLabel(Media $media, int $month): string
    {
        $calendarFeatures = CalendarFeatureHelper::extract($media);
        $tag              = $calendarFeatures['season'];
        $season           = match ($tag === null ? null : mb_strtolower($tag)) {
            'winter'                   => 'Winter',
            'spring', 'frühling'       => 'Frühling',
            'summer', 'sommer'         => 'Sommer',
            'autumn', 'fall', 'herbst' => 'Herbst',
            default                    => null,
        };

        return $season ?? match (true) {
            $month >= 3 && $month <= 5  => 'Frühling',
            $month >= 6 && $month <= 8  => 'Sommer',
            $month >= 9 && $month <= 11 => 'Herbst',
            default                     => 'Winter',
        };
    }

    /**
     * @param list<Media>                                              $items
     * @param callable(int $done, int $max, string $stage):void|null   $update
     * @param callable(Media): string                                  $bucketKey
     * @param callable(array<string, list<Media>>): list<ClusterDraft> $buildDrafts
     *
     * @return list<ClusterDraft>
     */
    private function groupSeasonDrafts(
        array $items,
        ?Context $ctx,
        ?callable $update,
        int $minimumMembers,
        callable $bucketKey,
        callable $buildDrafts,
    ): array {
        $timestamped      = $this->filterTimestampedItems($items);
        $timestampedCount = count($timestamped);
        $maxSteps         = max(1, $timestampedCount);

        $this->notifyProgress($update, 0, $maxSteps, sprintf('Filtern (%d)', $timestampedCount));

        $groups    = [];
        $processed = 0;
        $interval  = max(1, intdiv($maxSteps + self::PROGRESS_SEGMENTS - 1, self::PROGRESS_SEGMENTS));

        foreach ($timestamped as $media) {
            $groups[$bucketKey($media)][] = $media;
            ++$processed;

            if ($update !== null && ($processed % $interval === 0 || $processed === $maxSteps)) {
                $this->notifyProgress(
                    $update,
                    $processed,
                    $maxSteps,
                    sprintf('Gruppiere (%d/%d)', $processed, $maxSteps),
                );
            }
        }

        $eligibleGroups = $this->filterGroupsByMinItems($groups, $minimumMembers);

        $this->notifyProgress($update, $maxSteps, $maxSteps, 'Scoring & Metadaten');

        $drafts = $eligibleGroups === [] ? [] : $buildDrafts($eligibleGroups);

        if ($ctx instanceof Context) {
            foreach ($drafts as $draft) {
                $ctx->applyToDraft($draft);
            }
        }

        $this->notifyProgress(
            $update,
            $maxSteps,
            $maxSteps,
            sprintf('Abgeschlossen (%d Memories)', count($drafts)),
        );

        return $drafts;
    }
}
