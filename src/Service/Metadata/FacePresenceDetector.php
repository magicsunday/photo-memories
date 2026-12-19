<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Service\Metadata;

use MagicSunday\Memories\Contract\Metadata\FaceDetectionBackendInterface;
use MagicSunday\Memories\Contract\Metadata\VideoPosterFrameExtractorInterface;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Support\MimeType;

use function is_file;

/**
 * Detects faces on still images or poster frames extracted from videos.
 */
final class FacePresenceDetector implements SingleMetadataExtractorInterface
{
    public function __construct(
        private readonly FaceDetectionBackendInterface $backend,
        private readonly VideoPosterFrameExtractorInterface $posterFrames,
    ) {
    }

    public function supports(string $filepath, Media $media): bool
    {
        if ($media->isNoShow() || $media->isLowQuality()) {
            return false;
        }

        return MimeType::isImageOrVideo($media->getMime()) || $media->isVideo();
    }

    public function extract(string $filepath, Media $media): Media
    {
        if (!$this->supports($filepath, $media)) {
            return $media;
        }

        if ($media->getFacesCount() > 0 || $media->hasFaces()) {
            return $media;
        }

        if ($media->getPersons() !== null) {
            return $media;
        }

        $sourcePath = $filepath;
        $posterPath = null;

        if ($media->isVideo() || MimeType::isVideo($media->getMime())) {
            $posterPath = $this->posterFrames->createPosterFrame($filepath);

            if ($posterPath === null) {
                return $media;
            }

            $sourcePath = $posterPath;
        }

        if (!is_file($sourcePath)) {
            $this->posterFrames->cleanupPosterFrame($posterPath);

            return $media;
        }

        try {
            $result = $this->backend->detectFaces($sourcePath, $media);
        } finally {
            $this->posterFrames->cleanupPosterFrame($posterPath);
        }

        if (!$result->isAvailable()) {
            return $media;
        }

        $faces = $result->getFacesCount();

        if ($faces > 0) {
            $media->setHasFaces(true);
            $media->setFacesCount($faces);

            return $media;
        }

        $media->setHasFaces(false);
        $media->setFacesCount(0);

        return $media;
    }
}
