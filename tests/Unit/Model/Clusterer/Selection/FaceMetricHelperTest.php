<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Model\Clusterer\Selection;

use MagicSunday\Memories\Model\Clusterer\Selection\FaceMetricHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FaceMetricHelper::class)]
final class FaceMetricHelperTest extends TestCase
{
    #[Test]
    public function appliesTheExistingGroupAndCloseUpBoundaries(): void
    {
        self::assertFalse(FaceMetricHelper::isGroupShot(2, 0.10));
        self::assertTrue(FaceMetricHelper::isGroupShot(3));
        self::assertTrue(FaceMetricHelper::isGroupShot(3, 0.45));
        self::assertFalse(FaceMetricHelper::isGroupShot(3, 0.4501));
        self::assertSame(0.0, FaceMetricHelper::groupBonusScale(2));
        self::assertSame(0.25, FaceMetricHelper::groupBonusScale(3));
        self::assertSame(1.0, FaceMetricHelper::groupBonusScale(7));
        self::assertFalse(FaceMetricHelper::isDominantCloseUp(0.55));
        self::assertTrue(FaceMetricHelper::isDominantCloseUp(0.5501));
        self::assertSame(1.0, FaceMetricHelper::closeUpPenaltyFactor(1.4));
        self::assertNull(FaceMetricHelper::normaliseCoverage(null));
        self::assertSame(0.0, FaceMetricHelper::normaliseCoverage(-0.2));
    }
}
