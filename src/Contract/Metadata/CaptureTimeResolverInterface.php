<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract\Metadata;

use DateTimeImmutable;
use MagicSunday\Memories\Entity\Media;

/**
 * Resolves the local capture time and records the applicable timezone metadata.
 */
interface CaptureTimeResolverInterface
{
    public function resolve(Media $media): ?DateTimeImmutable;
}
