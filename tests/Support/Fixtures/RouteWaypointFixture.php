<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

/** A city waypoint shared by routing and presentation tests. */
final class RouteWaypointFixture
{
    /**
     * Return a stop with no region or country metadata.
     *
     * @return array{label: string, city: string, region: null, country: null, countryCode: null, count: int, first_seen_at: int, lat: float, lon: float}
     */
    public static function city(string $name, int $count, int $firstSeenAt, float $lat, float $lon): array
    {
        return [
            'label'         => $name,
            'city'          => $name,
            'region'        => null,
            'country'       => null,
            'countryCode'   => null,
            'count'         => $count,
            'first_seen_at' => $firstSeenAt,
            'lat'           => $lat,
            'lon'           => $lon,
        ];
    }
}
