<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

/**
 * Test helper script that simulates a slower slideshow:generate command.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Service\Slideshow\Fixture;

require_once __DIR__ . '/slideshow-runner-common.php';

exit(runSlideshowFixture($argv[2] ?? null, 'delayed stub video content', 300_000));
