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
 * Selects timestamped panoramas for both the session and over-years strategies.
 */
trait PanoramaCandidateTrait
{
    use MediaFilterTrait;

    /**
     * @param list<Media> $items
     *
     * @return list<Media>
     */
    private function filterPanoramaCandidates(array $items, float $minimumAspect): array
    {
        return $this->filterTimestampedItemsBy(
            $items,
            static function (Media $media) use ($minimumAspect): bool {
                $flag = $media->isPanorama();

                if ($flag !== null) {
                    return $flag;
                }

                $width  = $media->getWidth();
                $height = $media->getHeight();

                if ($width === null || $height === null || $height <= 0 || $width <= $height) {
                    return false;
                }

                return (float) $width / (float) $height >= $minimumAspect;
            },
        );
    }
}
