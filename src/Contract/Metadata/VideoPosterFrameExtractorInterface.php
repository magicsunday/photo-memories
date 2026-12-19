<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract\Metadata;

/**
 * Creates temporary images from video files and releases them after use.
 */
interface VideoPosterFrameExtractorInterface
{
    public function createPosterFrame(string $videoPath): ?string;

    public function cleanupPosterFrame(?string $posterPath): void;
}
