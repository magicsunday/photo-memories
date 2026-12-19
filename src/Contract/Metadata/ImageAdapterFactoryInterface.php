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
 * Opens an image for metadata sampling when a decoder can handle it.
 */
interface ImageAdapterFactoryInterface
{
    public function open(string $path): ?ImageAdapterInterface;
}
