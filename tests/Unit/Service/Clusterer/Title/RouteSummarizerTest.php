<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Service\Clusterer\Title;

use MagicSunday\Memories\Clusterer\ClusterDraft;
use MagicSunday\Memories\Service\Clusterer\Title\RouteSummarizer;
use MagicSunday\Memories\Service\Clusterer\Title\RouteSummary;
use MagicSunday\Memories\Test\Support\Fixtures\RouteWaypointFixture;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(RouteSummarizer::class)]
#[CoversClass(RouteSummary::class)]
#[CoversClass(ClusterDraft::class)]
final class RouteSummarizerTest extends TestCase
{
    #[Test]
    public function summarisesDominantWaypoints(): void
    {
        $summarizer = new RouteSummarizer();

        $cluster = new ClusterDraft(
            algorithm: 'vacation',
            params: [
                'time_range' => [
                    'from' => 0,
                    'to'   => 0,
                ],
                'travel_waypoints' => [
                    RouteWaypointFixture::city('Alpha', 6, 100, 0.0, 0.0),
                    RouteWaypointFixture::city('Beta', 4, 200, 0.0, 1.0),
                    RouteWaypointFixture::city('Gamma', 3, 300, 1.0, 1.0),
                    RouteWaypointFixture::city('Alpha', 1, 400, 0.0, 0.0),
                ],
            ],
            centroid: ['lat' => 0.0, 'lon' => 0.0],
            members: [],
        );

        $summary = $summarizer->summarize($cluster);

        self::assertNotNull($summary);
        self::assertSame('Alpha → Beta → Gamma', $summary->routeLabel);
        self::assertSame(3, $summary->stopCount);
        self::assertSame(2, $summary->legCount);
        self::assertSame('ca. 220 km', $summary->distanceLabel);
        self::assertSame('3 Stopps', $summary->stopLabel);
        self::assertSame('ca. 220 km • 3 Stopps', $summary->metricsLabel);
    }

    #[Test]
    public function returnsNullWhenNotEnoughStops(): void
    {
        $summarizer = new RouteSummarizer();

        $cluster = new ClusterDraft(
            algorithm: 'vacation',
            params: [
                'travel_waypoints' => [
                    RouteWaypointFixture::city('Alpha', 2, 100, 0.0, 0.0),
                    RouteWaypointFixture::city('Beta', 1, 200, 0.0, 1.0),
                ],
            ],
            centroid: ['lat' => 0.0, 'lon' => 0.0],
            members: [],
        );

        self::assertNull($summarizer->summarize($cluster));
    }
}
