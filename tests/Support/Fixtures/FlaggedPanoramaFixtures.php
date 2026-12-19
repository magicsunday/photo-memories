<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use DateTimeImmutable;
use MagicSunday\Memories\Entity\Media;

/** Supplies panorama fixtures whose flag may disagree with their aspect ratio. */
trait FlaggedPanoramaFixtures
{
    private function createFlaggedPanorama(
        int $id,
        DateTimeImmutable $takenAt,
        bool $flag,
        int $width,
        int $height,
    ): Media {
        return $this->makeMediaFixture(
            id: $id,
            filename: sprintf('flagged-%d.jpg', $id),
            takenAt: $takenAt,
            configure: static function (Media $media) use ($flag, $width, $height): void {
                $media->setWidth($width);
                $media->setHeight($height);
                $media->setIsPanorama($flag);
            },
        );
    }
}
