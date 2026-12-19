<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use Doctrine\ORM\EntityManagerInterface;
use MagicSunday\Memories\Command\FeedPreviewCommand;
use MagicSunday\Memories\Contract\Clusterer\ClusterConsolidatorInterface;
use MagicSunday\Memories\Model\Clusterer\ClusterEntityToDraftMapper;
use MagicSunday\Memories\Service\Clusterer\Pipeline\PerMediaCapStage;
use MagicSunday\Memories\Service\Clusterer\Selection\SelectionPolicyProvider;
use MagicSunday\Memories\Service\Feed\FeedBuilderInterface;
use MagicSunday\Memories\Service\Feed\FeedPersonalizationProfileProvider;
use Symfony\Component\Console\Tester\CommandTester;

/** Wires the real preview command with the default test configuration. */
final class FeedPreviewCommandFixture
{
    public static function createTester(
        EntityManagerInterface $entityManager,
        FeedBuilderInterface $feedBuilder,
        ClusterConsolidatorInterface $consolidator,
        ?PerMediaCapStage $perMediaCapStage = null,
    ): CommandTester {
        return new CommandTester(new FeedPreviewCommand(
            $entityManager,
            $feedBuilder,
            $consolidator,
            $perMediaCapStage ?? self::createPerMediaCapStage(),
            new ClusterEntityToDraftMapper(),
            new SelectionPolicyProvider(['default' => []], 'default'),
            self::createProfileProvider(),
            10,
        ));
    }

    public static function createPerMediaCapStage(int $defaultCap = 2): PerMediaCapStage
    {
        return new PerMediaCapStage(
            perMediaCap: $defaultCap,
            keepOrder: [],
            algorithmGroups: [],
            defaultAlgorithmGroup: 'default',
        );
    }

    private static function createProfileProvider(): FeedPersonalizationProfileProvider
    {
        return new FeedPersonalizationProfileProvider([
            'default' => [
                'min_score'           => 0.35,
                'min_members'         => 4,
                'max_per_day'         => 6,
                'max_total'           => 30,
                'max_per_algorithm'   => 8,
                'quality_floor'       => 0.3,
                'people_coverage_min' => 0.2,
                'recent_days'         => 30,
                'stale_days'          => 365,
                'recent_score_bonus'  => 0.05,
                'stale_score_penalty' => 0.04,
            ],
        ]);
    }
}
