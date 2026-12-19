<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support;

use MagicSunday\Memories\Service\Indexing\MediaFileLocatorInterface;
use MagicSunday\Memories\Service\Indexing\MediaIngestionPipelineInterface;

/** Provides strict mocks for command paths that must not touch the media index. */
trait ExpectsNoMediaIngestion
{
    /** @return array{MediaFileLocatorInterface, MediaIngestionPipelineInterface} */
    private function expectNoMediaIngestion(): array
    {
        $locator = $this->createMock(MediaFileLocatorInterface::class);
        $locator->expects(self::never())->method('locate');

        $pipeline = $this->createMock(MediaIngestionPipelineInterface::class);
        $pipeline->expects(self::never())->method('process');
        $pipeline->expects(self::never())->method('finalize');

        return [$locator, $pipeline];
    }
}
