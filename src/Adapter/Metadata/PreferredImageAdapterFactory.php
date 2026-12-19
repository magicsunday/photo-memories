<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Adapter\Metadata;

use MagicSunday\Memories\Contract\Metadata\ImageAdapterFactoryInterface;
use MagicSunday\Memories\Contract\Metadata\ImageAdapterInterface;

/**
 * Prefers Imagick's supported formats, falling back to GD if it cannot open the file.
 */
final readonly class PreferredImageAdapterFactory implements ImageAdapterFactoryInterface
{
    public function open(string $path): ?ImageAdapterInterface
    {
        return ImagickImageAdapter::fromFile($path) ?? GdImageAdapter::fromFile($path);
    }
}
