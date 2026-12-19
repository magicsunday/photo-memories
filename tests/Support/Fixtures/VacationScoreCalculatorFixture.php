<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use Closure;
use DateTimeImmutable;
use MagicSunday\Memories\Clusterer\Selection\SelectionProfileProvider;
use MagicSunday\Memories\Clusterer\Selection\VacationSelectionOptions;
use MagicSunday\Memories\Clusterer\Service\VacationScoreCalculator;
use MagicSunday\Memories\Service\Clusterer\Scoring\HolidayResolverInterface;
use MagicSunday\Memories\Service\Clusterer\Scoring\NullHolidayResolver;
use MagicSunday\Memories\Service\Clusterer\Title\LocalizedDateFormatter;
use MagicSunday\Memories\Service\Clusterer\Title\RouteSummarizer;
use MagicSunday\Memories\Service\Clusterer\Title\StoryTitleBuilder;
use MagicSunday\Memories\Test\Unit\Clusterer\Fixtures\RecordingMonitoringEmitter;
use MagicSunday\Memories\Test\Unit\Clusterer\Fixtures\VacationTestMemberSelector;
use MagicSunday\Memories\Utility\LocationHelper;

/** Build a real vacation scorer with consistent synthetic collaborators. */
final class VacationScoreCalculatorFixture
{
    /**
     * @param array<string, mixed> $telemetryOverrides
     *
     * @return VacationScoreCalculator
     */
    public static function create(
        LocationHelper $locationHelper,
        ?VacationSelectionOptions $options = null,
        ?Closure $curationFilter = null,
        array $telemetryOverrides = [],
        ?RecordingMonitoringEmitter $emitter = null,
        ?HolidayResolverInterface $holidayResolver = null,
        string $timezone = 'Europe/Berlin',
        float $movementThresholdKm = 35.0,
        int $minAwayDays = 3,
        int $minItemsPerDay = 4,
        int $minimumMemberFloor = 0,
        int $minMembers = 0,
        ?DateTimeImmutable $referenceDate = null,
        bool $enforceDynamicMinimum = false,
    ): VacationScoreCalculator {
        $defaultOptions    = $options ?? new VacationSelectionOptions();
        $selectionProfiles = new SelectionProfileProvider($defaultOptions, 'vacation');
        $routeSummarizer   = new RouteSummarizer();
        $dateFormatter     = new LocalizedDateFormatter();
        $storyTitleBuilder = new StoryTitleBuilder($routeSummarizer, $dateFormatter);

        return new VacationScoreCalculator(
            locationHelper: $locationHelper,
            memberSelector: new VacationTestMemberSelector($curationFilter, $telemetryOverrides),
            selectionProfiles: $selectionProfiles,
            storyTitleBuilder: $storyTitleBuilder,
            holidayResolver: $holidayResolver ?? new NullHolidayResolver(),
            timezone: $timezone,
            movementThresholdKm: $movementThresholdKm,
            minAwayDays: $minAwayDays,
            minItemsPerDay: $minItemsPerDay,
            minimumMemberFloor: $minimumMemberFloor,
            minMembers: $minMembers,
            monitoringEmitter: $emitter,
            referenceDate: $referenceDate,
            enforceDynamicMinimum: $enforceDynamicMinimum,
        );
    }
}
