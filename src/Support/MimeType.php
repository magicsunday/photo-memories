<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Support;

use function str_starts_with;

/**
 * Classifies MIME types independently of media records.
 */
final class MimeType
{
    public static function isImageOrVideo(?string $mime): bool
    {
        if ($mime === null) {
            return false;
        }

        return str_starts_with($mime, 'image/') || self::isVideo($mime);
    }

    public static function isVideo(?string $mime): bool
    {
        return $mime !== null && str_starts_with($mime, 'video/');
    }
}
