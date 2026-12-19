<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Service\Clusterer;

use ArrayObject;
use Doctrine\DBAL\Connection;
use MagicSunday\Memories\Clusterer\ClusterDraft;
use MagicSunday\Memories\Contract\Clusterer\ClusterConsolidatorInterface;
use MagicSunday\Memories\Contract\Clusterer\ClusterPersistenceInterface;
use MagicSunday\Memories\Contract\Clusterer\HybridClustererInterface;
use MagicSunday\Memories\Contract\Clusterer\ProgressHandleInterface;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Model\Clusterer\ClusterJobOptions;
use MagicSunday\Memories\Service\Clusterer\DefaultClusterJobRunner;
use MagicSunday\Memories\Service\Clusterer\NullProgressReporter;
use MagicSunday\Memories\Service\Metadata\MetadataFeatureVersion;
use MagicSunday\Memories\Test\Support\ClusterJobReadQueryFixtures;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Traversable;

use function iterator_to_array;

#[CoversClass(DefaultClusterJobRunner::class)]
final class DefaultClusterJobRunnerTest extends TestCase
{
    use ClusterJobReadQueryFixtures;

    #[Test]
    public function runReturnsEarlyWhenNoMedia(): void
    {
        $entityManager = $this->createMediaReadEntityManager();

        [$clusterer, $consolidator] = $this->expectNoClustering();

        $persistence = $this->expectNoPersistence();

        $runner  = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(false, null, null, false);

        $result = $runner->run($options, new NullProgressReporter());

        self::assertSame(0, $result->getTotalMediaCount());
        self::assertSame(0, $result->getLoadedMediaCount());
        self::assertSame(0, $result->getDraftCount());
        self::assertSame(0, $result->getConsolidatedCount());
        self::assertSame(0, $result->getPersistedCount());
        self::assertSame(0, $result->getDeletedCount());
        self::assertFalse($result->isDryRun());
    }

    #[Test]
    public function runPersistsConsolidatedDrafts(): void
    {
        $mediaOne = new Media('one.jpg', 'checksum-one', 1);
        $mediaOne->setFeatureVersion(MetadataFeatureVersion::CURRENT);

        $mediaTwo = new Media('two.jpg', 'checksum-two', 1);
        $mediaTwo->setFeatureVersion(MetadataFeatureVersion::CURRENT);

        $entityManager = $this->createMediaReadEntityManager([$mediaOne, $mediaTwo]);

        $drafts = [
            new ClusterDraft('algo-a', [], ['lat' => 0.0, 'lon' => 0.0], [1, 2]),
            new ClusterDraft('algo-b', [], ['lat' => 0.0, 'lon' => 0.0], [3, 4]),
        ];
        $consolidatedDrafts = [
            new ClusterDraft('algo-a', [], ['lat' => 0.0, 'lon' => 0.0], [1, 2]),
        ];

        /** @var ArrayObject<int, string> $events */
        $events = new ArrayObject();

        $clusterer = $this->createMock(HybridClustererInterface::class);
        $clusterer->expects(self::once())->method('countStrategies')->willReturn(1);
        $clusterer->expects(self::once())
            ->method('build')
            ->willReturnCallback(function (array $items, callable $onStart, callable $onDone, ?callable $progressFactory = null) use ($drafts, $events): array {
                self::assertNotContains('deleteAll', $events->getArrayCopy());
                self::assertCount(2, $items);
                $onStart('Strategy', 1, 1);
                self::assertNotNull($progressFactory);
                $progressHandle = $progressFactory('Strategy', 1, 1);
                self::assertInstanceOf(ProgressHandleInterface::class, $progressHandle);
                $progressHandle->setDetail('Zwischenschritt');
                $progressHandle->setProgress(1);
                $progressHandle->finish();
                $onDone('Strategy', 1, 1);

                return $drafts;
            });

        $consolidator = $this->createMock(ClusterConsolidatorInterface::class);
        $consolidator->expects(self::once())
            ->method('consolidate')
            ->willReturnCallback(function (array $inputDrafts, callable $callback) use ($consolidatedDrafts): array {
                self::assertCount(2, $inputDrafts);
                $callback(1, 2, 'stage');

                return $consolidatedDrafts;
            });

        $persistence = $this->createMock(ClusterPersistenceInterface::class);
        $persistence->expects(self::once())
            ->method('deleteAll')
            ->willReturnCallback(function () use ($events): int {
                $events->append('deleteAll');

                return 5;
            });
        $persistence->expects(self::never())->method('persistBatched');
        $persistence->expects(self::once())
            ->method('persistStreaming')
            ->willReturnCallback(function (iterable $persistedDrafts, ?callable $callback) use ($events): int {
                self::assertThat(
                    $persistedDrafts,
                    self::logicalOr(
                        self::isArray(),
                        self::isInstanceOf(Traversable::class),
                    ),
                );

                $persistedList = is_array($persistedDrafts)
                    ? $persistedDrafts
                    : iterator_to_array($persistedDrafts, preserve_keys: false);

                self::assertCount(1, $persistedList);
                self::assertContains('deleteAll', $events->getArrayCopy());
                self::assertNotNull($callback);
                $callback(1);

                return 1;
            });

        $runner  = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(false, null, null, true);

        $result = $runner->run($options, new NullProgressReporter());

        self::assertContains('deleteAll', $events->getArrayCopy());

        self::assertSame(2, $result->getTotalMediaCount());
        self::assertSame(2, $result->getLoadedMediaCount());
        self::assertSame(2, $result->getDraftCount());
        self::assertSame(1, $result->getConsolidatedCount());
        self::assertSame(1, $result->getPersistedCount());
        self::assertSame(5, $result->getDeletedCount());
        self::assertFalse($result->isDryRun());
    }

    #[Test]
    public function runPerformsDryRunWithoutPersistence(): void
    {
        $mediaOne = new Media('dry-one.jpg', 'checksum-dry-one', 1);
        $mediaOne->setFeatureVersion(MetadataFeatureVersion::CURRENT);

        $mediaTwo = new Media('dry-two.jpg', 'checksum-dry-two', 1);
        $mediaTwo->setFeatureVersion(MetadataFeatureVersion::CURRENT);

        $entityManager = $this->createMediaReadEntityManager([$mediaOne, $mediaTwo]);

        $drafts = [
            new ClusterDraft('algo-a', [], ['lat' => 0.0, 'lon' => 0.0], [1]),
            new ClusterDraft('algo-b', [], ['lat' => 0.0, 'lon' => 0.0], [2]),
        ];

        $clusterer = $this->createMock(HybridClustererInterface::class);
        $clusterer->expects(self::once())->method('countStrategies')->willReturn(2);
        $clusterer->expects(self::once())
            ->method('build')
            ->willReturnCallback(function (array $items, callable $onStart, callable $onDone, ?callable $progressFactory = null) use ($drafts): array {
                $onStart('Strategy A', 1, 2);
                self::assertNotNull($progressFactory);
                $progressHandle = $progressFactory('Strategy A', 1, 2);
                self::assertInstanceOf(ProgressHandleInterface::class, $progressHandle);
                $progressHandle->setDetail('Fortschritt');
                $progressHandle->setProgress(2);
                $progressHandle->finish();
                $onDone('Strategy A', 1, 2);

                return $drafts;
            });

        $consolidator = $this->createMock(ClusterConsolidatorInterface::class);
        $consolidator->expects(self::once())
            ->method('consolidate')
            ->willReturnCallback(function (array $inputDrafts, callable $callback): array {
                $callback(2, 2, 'stage');

                return $inputDrafts;
            });

        $persistence = $this->expectNoPersistence();

        $runner  = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(true, null, null, true);

        $result = $runner->run($options, new NullProgressReporter());

        self::assertSame(2, $result->getTotalMediaCount());
        self::assertSame(2, $result->getLoadedMediaCount());
        self::assertSame(2, $result->getDraftCount());
        self::assertSame(2, $result->getConsolidatedCount());
        self::assertSame(2, $result->getPersistedCount());
        self::assertSame(0, $result->getDeletedCount());
        self::assertTrue($result->isDryRun());
    }

    #[Test]
    public function runStopsWhenReplaceAndFeatureVersionIsOutdated(): void
    {
        $media = new Media('outdated.jpg', 'checksum-outdated', 1);

        $entityManager = $this->createMediaReadEntityManager([$media]);

        [$clusterer, $consolidator] = $this->expectNoClustering();

        $persistence = $this->expectNoPersistence();

        $runner  = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(false, null, null, true);

        $result = $runner->run($options, new NullProgressReporter());

        self::assertSame(1, $result->getTotalMediaCount());
        self::assertSame(1, $result->getLoadedMediaCount());
        self::assertSame(0, $result->getDraftCount());
        self::assertSame(0, $result->getConsolidatedCount());
        self::assertSame(0, $result->getPersistedCount());
        self::assertSame(0, $result->getDeletedCount());
        self::assertFalse($result->isDryRun());
    }

    #[Test]
    #[TestWith([false], 'no generated drafts')]
    #[TestWith([true], 'no drafts after consolidation')]
    public function replacingAnEmptyResultCommitsTheDeletion(bool $hasDraft): void
    {
        $media = new Media('indexed.jpg', 'checksum-indexed', 1);
        $media->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $entityManager = $this->createMediaReadEntityManager([$media]);
        $entityManager->method('getConnection')->willReturn(self::createStub(Connection::class));
        $entityManager->expects($this->once())->method('beginTransaction');
        $entityManager->expects($this->once())->method('commit');
        $entityManager->expects($this->never())->method('rollback');

        $clusterer = $this->createMock(HybridClustererInterface::class);
        $clusterer->expects($this->once())->method('countStrategies')->willReturn(1);
        $clusterer->expects($this->once())->method('build')->willReturn($hasDraft
            ? [new ClusterDraft('fixture', [], ['lat' => 0.0, 'lon' => 0.0], [1])]
            : []);

        $consolidator = $this->createMock(ClusterConsolidatorInterface::class);
        $consolidator->expects($this->exactly($hasDraft ? 1 : 0))->method('consolidate')->willReturn([]);

        $persistence = $this->createMock(ClusterPersistenceInterface::class);
        $persistence->expects($this->once())->method('deleteAll')->willReturn(4);
        $persistence->expects($this->never())->method('persistStreaming');

        $runner = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $result = $runner->run(new ClusterJobOptions(false, null, null, true), new NullProgressReporter());

        self::assertSame($hasDraft ? 1 : 0, $result->getDraftCount());
        self::assertSame(0, $result->getConsolidatedCount());
        self::assertSame(0, $result->getPersistedCount());
        self::assertSame(4, $result->getDeletedCount());
    }

    /**
     * @return array{HybridClustererInterface, ClusterConsolidatorInterface}
     */
    private function expectNoClustering(): array
    {
        $clusterer = $this->createMock(HybridClustererInterface::class);
        $clusterer->expects(self::never())->method('countStrategies');
        $clusterer->expects(self::never())->method('build');

        $consolidator = $this->createMock(ClusterConsolidatorInterface::class);
        $consolidator->expects(self::never())->method('consolidate');

        return [$clusterer, $consolidator];
    }

    private function expectNoPersistence(): ClusterPersistenceInterface
    {
        $persistence = $this->createMock(ClusterPersistenceInterface::class);
        $persistence->expects(self::never())->method('deleteAll');
        $persistence->expects(self::never())->method('persistBatched');
        $persistence->expects(self::never())->method('persistStreaming');

        return $persistence;
    }
}
