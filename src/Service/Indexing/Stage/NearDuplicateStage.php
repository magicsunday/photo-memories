<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Service\Indexing\Stage;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use MagicSunday\Memories\Contract\Indexing\DuplicateDistanceRecorderInterface;
use MagicSunday\Memories\Contract\Indexing\MediaIngestionStageInterface;
use MagicSunday\Memories\Contract\PerceptualHashCandidateLookupInterface;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Model\Indexing\MediaIngestionContext;

/**
 * Detects perceptually similar media and records their Hamming distance.
 */
final readonly class NearDuplicateStage implements MediaIngestionStageInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PerceptualHashCandidateLookupInterface $candidateLookup,
        private DuplicateDistanceRecorderInterface $duplicateRecorder,
        private int $maxHammingDistance = 6,
    ) {
        if ($this->maxHammingDistance < 0) {
            throw new InvalidArgumentException('Maximum Hamming distance must be zero or greater.');
        }
    }

    public function process(MediaIngestionContext $context): MediaIngestionContext
    {
        if ($context->isSkipped()) {
            return $context;
        }

        $media = $context->getMedia();

        if (!$media instanceof Media) {
            return $context;
        }

        if ($this->entityManager->contains($media) === false) {
            return $context;
        }

        $phash = $media->getPhash();

        if ($phash === null || $phash === '') {
            return $context;
        }

        $candidates = $this->candidateLookup->findNearestByPhash($phash, $this->maxHammingDistance);

        if ($candidates === []) {
            return $context;
        }

        foreach ($candidates as $candidate) {
            $other    = $candidate['media'];
            $distance = $candidate['distance'];

            if ($other === $media) {
                continue;
            }

            if ($distance > $this->maxHammingDistance) {
                continue;
            }

            if ($context->isDryRun()) {
                continue;
            }

            $this->duplicateRecorder->recordDistance($media, $other, $distance);
        }

        return $context;
    }
}
