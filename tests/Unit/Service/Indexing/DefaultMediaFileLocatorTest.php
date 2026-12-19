<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Service\Indexing;

use MagicSunday\Memories\Service\Indexing\DefaultMediaFileLocator;
use MagicSunday\Memories\Test\Support\ManagesTestDirectories;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

use function array_values;
use function file_put_contents;
use function iterator_to_array;
use function mkdir;
use function sort;

#[CoversClass(DefaultMediaFileLocator::class)]
final class DefaultMediaFileLocatorTest extends TestCase
{
    use ManagesTestDirectories;

    #[Test]
    public function locateReturnsOnlyConfiguredExtensions(): void
    {
        $baseDir = $this->createTempDir('memories-indexing');

        file_put_contents($baseDir . '/keep.jpg', 'jpg');
        file_put_contents($baseDir . '/clip.mov', 'mov');
        file_put_contents($baseDir . '/ignore.txt', 'txt');

        mkdir($baseDir . '/nested');
        file_put_contents($baseDir . '/nested/also.png', 'png');
        file_put_contents($baseDir . '/nested/skip.gif', 'gif');

        $locator = new DefaultMediaFileLocator(['jpg', 'png'], ['mov']);

        $result = array_values(iterator_to_array($locator->locate($baseDir)));
        sort($result);

        $expected = [
            $baseDir . '/clip.mov',
            $baseDir . '/keep.jpg',
            $baseDir . '/nested/also.png',
        ];
        sort($expected);

        self::assertSame($expected, $result);
    }

    #[Test]
    public function locateRespectsMaxFilesLimit(): void
    {
        $baseDir = $this->createTempDir('memories-indexing');

        file_put_contents($baseDir . '/one.jpg', '1');
        file_put_contents($baseDir . '/two.jpg', '2');
        file_put_contents($baseDir . '/three.jpg', '3');

        $locator = new DefaultMediaFileLocator(['jpg'], []);

        $limited = iterator_to_array($locator->locate($baseDir, 2));

        self::assertCount(2, $limited);
    }
}
