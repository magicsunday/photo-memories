<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use MagicSunday\Memories\Clusterer\Contract\HomeLocatorInterface;

/** Supply the same configured and observed home without deriving it from media. */
final readonly class FixedHomeLocator implements HomeLocatorInterface
{
    /** @param array{lat: float, lon: float, radius_km: float, country: string|null, timezone_offset: int|null} $home */
    public function __construct(private array $home)
    {
    }

    /** {@inheritDoc} */
    public function determineHome(array $items): array
    {
        return $this->home;
    }

    /** {@inheritDoc} */
    public function getConfiguredHome(): array
    {
        return [
            'lat'       => $this->home['lat'],
            'lon'       => $this->home['lon'],
            'radius_km' => $this->home['radius_km'],
        ];
    }
}
