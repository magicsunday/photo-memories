<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use MagicSunday\Memories\Service\Feed\AlgorithmLabelProvider;
use MagicSunday\Memories\Service\Feed\FeedPersonalizationProfileProvider;
use MagicSunday\Memories\Service\Feed\FeedUserPreferenceStorage;
use MagicSunday\Memories\Service\Feed\NotificationPlanner;
use MagicSunday\Memories\Service\Feed\StoryboardTextGenerator;

/** Supplies the presentation services for the unit feed and storyboard snapshot scenarios. */
final readonly class FeedControllerPresentationFixture
{
    private function __construct(
        public FeedPersonalizationProfileProvider $profiles,
        public FeedUserPreferenceStorage $preferences,
        public StoryboardTextGenerator $storyboards,
        public NotificationPlanner $notifications,
        public AlgorithmLabelProvider $labels,
    ) {
    }

    public static function forUnitFeed(string $preferencesPath): self
    {
        return new self(
            self::profiles(minimumMembers: 3, dailyLimit: 24, totalLimit: 120),
            new FeedUserPreferenceStorage($preferencesPath),
            new StoryboardTextGenerator(),
            new NotificationPlanner([
                'push' => [
                    'lead_times' => ['P0D'],
                    'send_time'  => '09:00',
                    'timezone'   => 'UTC',
                ],
            ], '09:00', 'UTC'),
            new AlgorithmLabelProvider(['holiday_event' => 'Feiertage']),
        );
    }

    public static function forStoryboardSnapshot(string $preferencesPath): self
    {
        return new self(
            self::profiles(minimumMembers: 1, dailyLimit: 12, totalLimit: 60),
            new FeedUserPreferenceStorage($preferencesPath),
            new StoryboardTextGenerator('de', ['de']),
            new NotificationPlanner(),
            new AlgorithmLabelProvider([
                'familienevent_story_1' => 'Familienevent (Teil 1)',
                'familienevent_story_2' => 'Familienevent (Teil 2)',
                'familienevent_story_3' => 'Familienevent (Teil 3)',
            ]),
        );
    }

    private static function profiles(int $minimumMembers, int $dailyLimit, int $totalLimit): FeedPersonalizationProfileProvider
    {
        return new FeedPersonalizationProfileProvider([
            'default' => [
                'min_score'           => 0.0,
                'min_members'         => $minimumMembers,
                'max_per_day'         => $dailyLimit,
                'max_total'           => $totalLimit,
                'max_per_algorithm'   => $dailyLimit,
                'quality_floor'       => 0.0,
                'people_coverage_min' => 0.0,
                'recent_days'         => 0,
                'stale_days'          => 0,
                'recent_score_bonus'  => 0.0,
                'stale_score_penalty' => 0.0,
            ],
        ]);
    }
}
