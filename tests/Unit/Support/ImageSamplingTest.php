<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Support;

use MagicSunday\Memories\Support\ImageSampling;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function dirname;

#[CoversClass(ImageSampling::class)]
final class ImageSamplingTest extends TestCase
{
    #[Test]
    public function selectsAThumbnailByPathBeforeFallingBackToTheOriginal(): void
    {
        $earlier = dirname(__DIR__, 3) . '/composer.json';
        $later   = __FILE__;
        $missing = dirname($earlier) . '/a-missing-image.png';

        self::assertSame($earlier, ImageSampling::resolveSource([100 => $later, 400 => $earlier], $later));
        self::assertSame($later, ImageSampling::resolveSource([400 => $earlier, 100 => $missing], $later));
        self::assertNull(ImageSampling::resolveSource(null, $missing));
    }

    #[Test]
    public function convertsLumaInRowMajorOrderUsingTheExistingWeights(): void
    {
        $luma = ImageSampling::lumaMatrixFromRgb([
            [[255.0, 0.0, 0.0], [0.0, 255.0, 0.0]],
            [[0.0, 0.0, 255.0], [0.0, 0.0, 0.0]],
        ]);

        self::assertEqualsWithDelta([[76.245, 149.685], [29.07, 0.0]], $luma, 0.0000001);
    }
}
