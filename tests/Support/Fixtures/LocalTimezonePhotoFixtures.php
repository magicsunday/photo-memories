<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use DateTimeImmutable;
use DateTimeZone;
use MagicSunday\Memories\Entity\Media;

/** The same photo timestamps exercise local-day grouping directly and through the strategy. */
trait LocalTimezonePhotoFixtures
{
    /**
     * @return array{list<Media>, array{lat: float, lon: float, radius_km: float, country: string, timezone_offset: int}}
     */
    private function localTimezonePhotoFixtures(): array
    {
        $home = [
            'lat'             => 52.5200,
            'lon'             => 13.4050,
            'radius_km'       => 12.0,
            'country'         => 'de',
            'timezone_offset' => 60,
        ];

        $newYork = $this->makeLocation(
            'nyc',
            'New York, USA',
            40.7128,
            -74.0060,
            city: 'New York',
            country: 'United States',
        );

        $tokyo = $this->makeLocation(
            'tokyo',
            'Tokyo, Japan',
            35.6762,
            139.6503,
            city: 'Tokyo',
            country: 'Japan',
        );

        $items = [];

        $items[] = $this->makeMediaFixture(
            5000,
            'nyc-evening.jpg',
            new DateTimeImmutable('2024-02-10 23:30:00', new DateTimeZone('America/New_York')),
            $newYork->getLat(),
            $newYork->getLon(),
            $newYork,
            static function (Media $media): void {
                $media->setTimezoneOffsetMin(-300);
            },
        );

        $items[] = $this->makeMediaFixture(
            5001,
            'nyc-midnight.jpg',
            new DateTimeImmutable('2024-02-11 00:15:00', new DateTimeZone('America/New_York')),
            $newYork->getLat(),
            $newYork->getLon(),
            $newYork,
            static function (Media $media): void {
                $media->setTimezoneOffsetMin(-300);
            },
        );

        $items[] = $this->makeMediaFixture(
            5002,
            'tokyo-morning.jpg',
            new DateTimeImmutable('2024-02-15 09:05:00', new DateTimeZone('Asia/Tokyo')),
            $tokyo->getLat(),
            $tokyo->getLon(),
            $tokyo,
        );

        return [$items, $home];
    }

    /**
     * @param array<string, array{localTimezoneIdentifier: string, localTimezoneOffset: int|null, photoCount: int}> $days
     */
    private function assertLocalTimezonePhotoGrouping(array $days): void
    {
        self::assertArrayHasKey('2024-02-10', $days);
        self::assertArrayHasKey('2024-02-11', $days);
        self::assertArrayHasKey('2024-02-15', $days);

        self::assertSame('-05:00', $days['2024-02-10']['localTimezoneIdentifier']);
        self::assertSame(-300, $days['2024-02-10']['localTimezoneOffset']);
        self::assertSame(1, $days['2024-02-10']['photoCount']);

        self::assertSame('-05:00', $days['2024-02-11']['localTimezoneIdentifier']);
        self::assertSame(-300, $days['2024-02-11']['localTimezoneOffset']);

        self::assertSame('Asia/Tokyo', $days['2024-02-15']['localTimezoneIdentifier']);
        self::assertSame(540, $days['2024-02-15']['localTimezoneOffset']);
    }
}
