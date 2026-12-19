<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Model;

/**
 * Version of the feature schema stored on indexed media.
 */
final class MediaFeatureSchema
{
    public const int PIPELINE_VERSION = 1;

    private function __construct()
    {
    }
}
