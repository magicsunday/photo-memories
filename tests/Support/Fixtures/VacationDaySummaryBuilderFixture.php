<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use MagicSunday\Memories\Clusterer\DaySummaryStage\AwayFlagStage;
use MagicSunday\Memories\Clusterer\DaySummaryStage\CohortPresenceStage;
use MagicSunday\Memories\Clusterer\DaySummaryStage\DensityStage;
use MagicSunday\Memories\Clusterer\DaySummaryStage\GpsMetricsStage;
use MagicSunday\Memories\Clusterer\DaySummaryStage\InitializationStage;
use MagicSunday\Memories\Clusterer\DefaultDaySummaryBuilder;
use MagicSunday\Memories\Clusterer\Service\BaseLocationResolver;
use MagicSunday\Memories\Clusterer\Service\GeoDbscanHelper;
use MagicSunday\Memories\Clusterer\Service\PoiClassifier;
use MagicSunday\Memories\Clusterer\Service\StaypointDetector;
use MagicSunday\Memories\Clusterer\Service\TimezoneResolver;

/** Assembles the real day stages for the vacation strategy and segment tests. */
final class VacationDaySummaryBuilderFixture
{
    public static function create(
        string $timezone,
        float $outlierRadiusKm,
        int $outlierMinSamples,
        int $minItemsPerDay,
        bool $includeCohortPresence = false,
    ): DefaultDaySummaryBuilder {
        $timezoneResolver = new TimezoneResolver($timezone);
        $stages           = [new InitializationStage($timezoneResolver, new PoiClassifier(), $timezone)];

        if ($includeCohortPresence) {
            $stages[] = new CohortPresenceStage();
        }

        $stages[] = new GpsMetricsStage(new GeoDbscanHelper(), new StaypointDetector(), $outlierRadiusKm, $outlierMinSamples, $minItemsPerDay);
        $stages[] = new DensityStage();
        $stages[] = new AwayFlagStage($timezoneResolver, new BaseLocationResolver());

        return new DefaultDaySummaryBuilder($stages);
    }
}
