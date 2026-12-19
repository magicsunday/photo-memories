<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support;

use MagicSunday\Memories\Command\MemoriesCurateCommand;
use MagicSunday\Memories\Contract\Clusterer\ClusterJobRunnerInterface;
use MagicSunday\Memories\Contract\Feed\FeedExportServiceInterface;
use MagicSunday\Memories\Enum\Feed\FeedExportStage;
use MagicSunday\Memories\Model\Clusterer\ClusterJobResult;
use MagicSunday\Memories\Model\Feed\FeedExportResult;
use MagicSunday\Memories\Service\Explainability\ClusterModelCardWriter;
use MagicSunday\Memories\Service\Indexing\MediaFileLocatorInterface;
use MagicSunday\Memories\Service\Indexing\MediaIngestionPipelineInterface;
use MagicSunday\Memories\Service\Metadata\MetadataQaReportCollector;

use function sys_get_temp_dir;
use function uniqid;

/** Builds a curate command without external collaborators for command tests. */
trait CreatesCurateCommandFixtures
{
    /**
     * @param array<string, string> $groups
     * @param array<string, string> $aliases
     */
    private function createCurateCommandFixture(array $groups, array $aliases, string $mediaPath): MemoriesCurateCommand
    {
        $locator     = self::createStub(MediaFileLocatorInterface::class);
        $pipeline    = self::createStub(MediaIngestionPipelineInterface::class);
        $qaCollector = new MetadataQaReportCollector();
        $runner      = self::createStub(ClusterJobRunnerInterface::class);
        $runner->method('run')->willReturn(new ClusterJobResult(0, 0, 0, 0, 0, 0, false, null, []));
        $export = self::createStub(FeedExportServiceInterface::class);
        $export->method('export')->willReturn(new FeedExportResult(
            'out',
            'images',
            null,
            0,
            0,
            0,
            FeedExportStage::Curated,
            [
                FeedExportStage::Raw->value     => 0,
                FeedExportStage::Merged->value  => 0,
                FeedExportStage::Curated->value => 0,
            ],
        ));

        return new MemoriesCurateCommand(
            $locator,
            $pipeline,
            $qaCollector,
            $runner,
            $export,
            $this->createModelCardWriter(),
            $groups,
            $aliases,
            $mediaPath,
        );
    }

    private function createModelCardWriter(): ClusterModelCardWriter
    {
        $directory = sys_get_temp_dir() . '/memories-modelcards-' . uniqid('', true);

        return new ClusterModelCardWriter($directory);
    }
}
