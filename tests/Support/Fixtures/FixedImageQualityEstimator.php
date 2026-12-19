<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use MagicSunday\Memories\Contract\Clusterer\ImageQualityEstimatorInterface;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Model\Clusterer\ImageQualityScore;

/** Return the selected score for every fixture, regardless of media kind. */
final readonly class FixedImageQualityEstimator implements ImageQualityEstimatorInterface
{
    /** Supply the score to feed into the real aggregator. */
    public function __construct(private ImageQualityScore $score)
    {
    }

    /** {@inheritDoc} */
    public function scoreStill(Media $media): ImageQualityScore
    {
        return $this->score;
    }

    /** {@inheritDoc} */
    public function scoreVideo(Media $media): ImageQualityScore
    {
        return $this->score;
    }
}
