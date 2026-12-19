<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Integration\Service\Clusterer;

use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use MagicSunday\Memories\Clusterer\ClusterDraft;
use MagicSunday\Memories\Contract\Clusterer\ClusterBuildProgressCallbackInterface;
use MagicSunday\Memories\Contract\Clusterer\ClusterConsolidatorInterface;
use MagicSunday\Memories\Contract\Clusterer\HybridClustererInterface;
use MagicSunday\Memories\Contract\Clusterer\ProgressHandleInterface;
use MagicSunday\Memories\Contract\Clusterer\ProgressReporterInterface;
use MagicSunday\Memories\Contract\MemberMediaLookupInterface;
use MagicSunday\Memories\Entity\Cluster;
use MagicSunday\Memories\Entity\ClusterMember;
use MagicSunday\Memories\Entity\Location;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Model\Clusterer\ClusterJobOptions;
use MagicSunday\Memories\Model\Clusterer\ClusterJobTelemetry;
use MagicSunday\Memories\Service\Clusterer\ClusterPersistenceService;
use MagicSunday\Memories\Service\Clusterer\DefaultClusterJobRunner;
use MagicSunday\Memories\Service\Clusterer\NullProgressReporter;
use MagicSunday\Memories\Service\Clusterer\Selection\ClusterMemberSelectorInterface;
use MagicSunday\Memories\Service\Clusterer\Selection\MemberSelectionContext;
use MagicSunday\Memories\Service\Clusterer\Selection\MemberSelectionResult;
use MagicSunday\Memories\Service\Clusterer\Selection\SelectionPolicyProvider;
use MagicSunday\Memories\Service\Feed\CoverPickerInterface;
use MagicSunday\Memories\Service\Metadata\MetadataFeatureVersion;
use MagicSunday\Memories\Test\Support\ClusterJobReadQueryFixtures;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

#[CoversClass(DefaultClusterJobRunner::class)]
final class DefaultClusterJobRunnerTest extends TestCase
{
    use ClusterJobReadQueryFixtures;

    #[Test]
    public function itKeepsPersistedClustersWhenAbortingAfterFirstStrategy(): void
    {
        $mediaOne = $this->makeMedia(1, '/one.jpg', new DateTimeImmutable('2024-01-10T08:00:00+00:00'));
        $mediaOne->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaOne->setMime('image/jpeg');
        $mediaOne->setIsVideo(false);

        $mediaTwo = $this->makeMedia(2, '/two.jpg', new DateTimeImmutable('2024-01-10T09:00:00+00:00'));
        $mediaTwo->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaTwo->setMime('image/jpeg');
        $mediaTwo->setIsVideo(false);

        $readEntityManager = $this->createMediaReadEntityManager([$mediaOne, $mediaTwo]);

        $drafts = [
            new ClusterDraft('algo-one', [], ['lat' => 1.0, 'lon' => 1.0], [1]),
            new ClusterDraft('algo-two', [], ['lat' => 2.0, 'lon' => 2.0], [2]),
        ];

        $clusterer    = new SequenceHybridClusterer($drafts);
        $consolidator = new PassthroughClusterConsolidator();

        $storedClusters  = [];
        $pendingClusters = [];
        $flushCalls      = 0;

        $clusterEntityManager = self::createStub(EntityManagerInterface::class);
        $clusterEntityManager->method('persist')->willReturnCallback(
            static function (object $entity) use (&$pendingClusters): void {
                if ($entity instanceof Cluster) {
                    $pendingClusters[] = $entity;
                }
            }
        );
        $clusterEntityManager->method('clear')->willReturnCallback(
            static function () use (&$pendingClusters): void {
                $pendingClusters = [];
            }
        );
        $clusterEntityManager->method('createQueryBuilder')->willReturnCallback(
            fn (): QueryBuilder => $this->createEmptyResultQueryBuilder()
        );
        $clusterEntityManager->method('flush')->willReturnCallback(
            static function () use (&$pendingClusters, &$storedClusters, &$flushCalls): void {
                ++$flushCalls;

                foreach ($pendingClusters as $entity) {
                    $storedClusters[] = $entity;
                }

                $pendingClusters = [];
            }
        );

        $mediaLookup  = new InMemoryMemberMediaLookup([$mediaOne, $mediaTwo]);
        $memberSelect = new FailingAfterFirstClusterMemberSelector();
        $coverPicker  = new FirstCoverPicker();
        $persistence  = new ClusterPersistenceService(
            em: $clusterEntityManager,
            mediaLookup: $mediaLookup,
            memberSelector: $memberSelect,
            policyProvider: $this->createPolicyProvider(),
            coverPicker: $coverPicker,
            defaultBatchSize: 10,
            maxMembers: 50,
            fingerprintLookupBatchSize: 10,
        );

        $runner  = new DefaultClusterJobRunner($readEntityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(false, null, null, false);

        try {
            $runner->run($options, new NullProgressReporter());
            self::fail('Expected simulated abort to bubble up.');
        } catch (RuntimeException $exception) {
            self::assertSame('Simulated abort while curating', $exception->getMessage());
        }

        self::assertSame(1, $flushCalls, 'Exactly one cluster flush should complete before aborting.');
        self::assertCount(1, $storedClusters, 'Clusters persisted before abort should remain available.');
        self::assertSame('algo-one', $storedClusters[0]->getAlgorithm());
        self::assertSame(1, $storedClusters[0]->getMembersCount());
    }

    #[Test]
    public function itRollsBackReplacedClustersWhenPersistenceThrows(): void
    {
        $entityManager = $this->createSqliteEntityManager();
        $this->createClusterSchema($entityManager);

        $mediaOne        = new Media('/one.jpg', str_pad('1', 64, '0', STR_PAD_LEFT), 1024);
        $mediaOneTakenAt = new DateTimeImmutable('2024-02-10T08:00:00+00:00');
        $mediaOne->setTakenAt($mediaOneTakenAt);
        $mediaOne->setCapturedLocal($mediaOneTakenAt);
        $mediaOne->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaOne->setMime('image/jpeg');
        $mediaOne->setIsVideo(false);

        $mediaTwo        = new Media('/two.jpg', str_pad('2', 64, '0', STR_PAD_LEFT), 1024);
        $mediaTwoTakenAt = new DateTimeImmutable('2024-02-10T09:00:00+00:00');
        $mediaTwo->setTakenAt($mediaTwoTakenAt);
        $mediaTwo->setCapturedLocal($mediaTwoTakenAt);
        $mediaTwo->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaTwo->setMime('image/jpeg');
        $mediaTwo->setIsVideo(false);

        $entityManager->persist($mediaOne);
        $entityManager->persist($mediaTwo);
        $entityManager->flush();

        $existingCluster = new Cluster('story', 'legacy', [], ['lat' => 0.0, 'lon' => 0.0], [self::mediaId($mediaOne)]);
        $entityManager->persist($existingCluster);
        $entityManager->flush();

        $clusterer = new SequenceHybridClusterer([
            new ClusterDraft('replacement', [], ['lat' => 1.0, 'lon' => 1.0], [self::mediaId($mediaOne), self::mediaId($mediaTwo)]),
        ]);
        $consolidator = new PassthroughClusterConsolidator();

        $persistence = $this->createDefaultPersistence($entityManager, new EntityManagerMemberMediaLookup($entityManager), 1);

        $runner  = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(false, null, null, true);

        try {
            $runner->run($options, $this->createFailingProgressReporter('💾 Speichern'));
            self::fail('Expected simulated persistence failure to bubble up.');
        } catch (RuntimeException $exception) {
            self::assertSame('Simulated persistence failure', $exception->getMessage());
        }

        $connection   = $entityManager->getConnection();
        $clusterCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM memories_cluster');
        self::assertSame(1, $clusterCount, 'Original clusters should be restored after rollback.');
        $algorithm = $connection->fetchOne('SELECT strategy FROM memories_cluster LIMIT 1');
        self::assertSame('legacy', $algorithm);
    }

    #[Test]
    public function itProvidesTelemetryAfterSuccessfulConsolidation(): void
    {
        $entityManager = $this->createSqliteEntityManager();
        $this->createClusterSchema($entityManager);

        $start = new DateTimeImmutable('2024-03-01T08:00:00+00:00');
        $end   = new DateTimeImmutable('2024-03-02T18:30:00+00:00');

        $mediaOne = new Media('/telemetry-one.jpg', str_pad('11', 64, '1', STR_PAD_RIGHT), 2048);
        $mediaOne->setTakenAt($start);
        $mediaOne->setCapturedLocal($start);
        $mediaOne->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaOne->setMime('image/jpeg');
        $mediaOne->setIsVideo(false);

        $mediaTwo = new Media('/telemetry-two.jpg', str_pad('22', 64, '2', STR_PAD_RIGHT), 2048);
        $mediaTwo->setTakenAt($end);
        $mediaTwo->setCapturedLocal($end);
        $mediaTwo->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaTwo->setMime('image/jpeg');
        $mediaTwo->setIsVideo(false);

        $entityManager->persist($mediaOne);
        $entityManager->persist($mediaTwo);
        $entityManager->flush();

        $clusterer = new SequenceHybridClusterer([
            new ClusterDraft(
                'algo-telemetry',
                [
                    'score'      => 0.95,
                    'time_range' => [
                        'from' => $start->getTimestamp(),
                        'to'   => $end->getTimestamp(),
                    ],
                ],
                ['lat' => 10.0, 'lon' => 20.0],
                [self::mediaId($mediaOne), self::mediaId($mediaTwo)],
                'sunny-days',
            ),
        ]);

        $consolidator = new PassthroughClusterConsolidator();

        $persistence = $this->createDefaultPersistence($entityManager, new EntityManagerMemberMediaLookup($entityManager), 1);

        $runner  = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(false, null, null, false);

        $result = $runner->run($options, new NullProgressReporter());

        $telemetry = $result->getTelemetry();
        self::assertSame(1, $telemetry->getStageCount(ClusterJobTelemetry::STAGE_DRAFTS));
        self::assertSame(1, $telemetry->getStageCount(ClusterJobTelemetry::STAGE_CONSOLIDATED));

        $topClusters = $telemetry->getTopClusters();
        self::assertCount(1, $topClusters);

        $summary = $topClusters[0];
        self::assertSame('algo-telemetry', $summary->getAlgorithm());
        self::assertSame('sunny-days', $summary->getStoryline());
        self::assertSame(2, $summary->getMemberCount());
        self::assertSame(0.95, $summary->getScore());
        self::assertNotNull($summary->getTimeRange());
        self::assertSame($start->getTimestamp(), $summary->getTimeRange()->getFrom()->getTimestamp());
        self::assertSame($end->getTimestamp(), $summary->getTimeRange()->getTo()->getTimestamp());
    }

    #[Test]
    public function itReportsTelemetryDuringDryRun(): void
    {
        $entityManager = $this->createSqliteEntityManager();
        $this->createClusterSchema($entityManager);

        $first  = new DateTimeImmutable('2024-04-05T06:00:00+00:00');
        $second = new DateTimeImmutable('2024-04-06T06:00:00+00:00');

        $mediaA = new Media('/dry-a.jpg', str_pad('33', 64, '3', STR_PAD_RIGHT), 1024);
        $mediaA->setTakenAt($first);
        $mediaA->setCapturedLocal($first);
        $mediaA->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaA->setMime('image/jpeg');
        $mediaA->setIsVideo(false);

        $mediaB = new Media('/dry-b.jpg', str_pad('44', 64, '4', STR_PAD_RIGHT), 1024);
        $mediaB->setTakenAt($second);
        $mediaB->setCapturedLocal($second);
        $mediaB->setFeatureVersion(MetadataFeatureVersion::CURRENT);
        $mediaB->setMime('image/jpeg');
        $mediaB->setIsVideo(false);

        $entityManager->persist($mediaA);
        $entityManager->persist($mediaB);
        $entityManager->flush();

        $clusterer = new SequenceHybridClusterer([
            new ClusterDraft(
                'algo-high',
                [
                    'score'      => 2.0,
                    'time_range' => [
                        'from' => $first->getTimestamp(),
                        'to'   => $first->getTimestamp(),
                    ],
                ],
                ['lat' => 0.0, 'lon' => 0.0],
                [self::mediaId($mediaA)],
                'top-story',
            ),
            new ClusterDraft(
                'algo-low',
                [
                    'score'      => 0.5,
                    'time_range' => [
                        'from' => $second->getTimestamp(),
                        'to'   => $second->getTimestamp(),
                    ],
                ],
                ['lat' => 1.0, 'lon' => 1.0],
                [self::mediaId($mediaB)],
                'backup-story',
            ),
        ]);

        $consolidator = new PassthroughClusterConsolidator();
        $persistence  = $this->createDefaultPersistence($entityManager, new InMemoryMemberMediaLookup([$mediaA, $mediaB]), 10);

        $runner  = new DefaultClusterJobRunner($entityManager, $clusterer, $consolidator, $persistence);
        $options = new ClusterJobOptions(true, null, null, false);

        $result = $runner->run($options, new NullProgressReporter());

        self::assertTrue($result->isDryRun());

        $telemetry = $result->getTelemetry();
        self::assertSame(2, $telemetry->getStageCount(ClusterJobTelemetry::STAGE_DRAFTS));
        self::assertSame(2, $telemetry->getStageCount(ClusterJobTelemetry::STAGE_CONSOLIDATED));

        $topClusters = $telemetry->getTopClusters();
        self::assertCount(2, $topClusters);
        self::assertSame('algo-high', $topClusters[0]->getAlgorithm());
        self::assertSame('top-story', $topClusters[0]->getStoryline());
        self::assertSame(1, $topClusters[0]->getMemberCount());
        self::assertSame(2.0, $topClusters[0]->getScore());
        self::assertSame('algo-low', $topClusters[1]->getAlgorithm());
        self::assertSame(0.5, $topClusters[1]->getScore());
    }

    private function createDefaultPersistence(
        EntityManagerInterface $entityManager,
        MemberMediaLookupInterface $mediaLookup,
        int $batchSize,
    ): ClusterPersistenceService {
        return new ClusterPersistenceService(
            em: $entityManager,
            mediaLookup: $mediaLookup,
            memberSelector: new IdentityClusterMemberSelector(),
            policyProvider: $this->createPolicyProvider(),
            coverPicker: new NullCoverPicker(),
            defaultBatchSize: $batchSize,
            maxMembers: 50,
            fingerprintLookupBatchSize: 10,
        );
    }

    private function createFailingProgressReporter(string $headlineToThrow): ProgressReporterInterface
    {
        $noop    = new NullProgressReporter();
        $failing = self::createStub(ProgressHandleInterface::class);
        $failing->method('createChildHandle')->willReturnCallback($noop->create(...));
        $failing->method('advance')->willReturnCallback(static function (): void {
            static $thrown = false;

            if (!$thrown) {
                $thrown = true;

                throw new RuntimeException('Simulated persistence failure');
            }
        });

        $reporter = self::createStub(ProgressReporterInterface::class);
        $reporter->method('create')->willReturnCallback(
            static fn (string $section, string $headline, int $max): ProgressHandleInterface => $headline === $headlineToThrow
                ? $failing
                : $noop->create($section, $headline, $max),
        );

        return $reporter;
    }

    private function createSqliteEntityManager(): EntityManagerInterface
    {
        $config = ORMSetup::createAttributeMetadataConfiguration(
            paths: [dirname(__DIR__, 4) . '/src/Entity'],
            isDevMode: true,
        );
        $config->enableNativeLazyObjects(true);

        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);

        return new EntityManager($connection, $config);
    }

    private function createPolicyProvider(): SelectionPolicyProvider
    {
        $config     = Yaml::parseFile(dirname(__DIR__, 4) . '/config/parameters/selection.yaml');
        $parameters = $config['parameters'] ?? [];

        return new SelectionPolicyProvider(
            $parameters['memories.selection.profiles'] ?? [],
            $parameters['memories.selection.default_profile'] ?? 'default',
            $parameters['memories.selection.algorithm_profiles'] ?? [],
            $parameters['memories.selection.profile_constraints'] ?? [],
        );
    }

    private function createClusterSchema(EntityManagerInterface $entityManager): void
    {
        $schemaTool = new SchemaTool($entityManager);

        $schemaTool->createSchema([
            $entityManager->getClassMetadata(Media::class),
            $entityManager->getClassMetadata(Location::class),
            $entityManager->getClassMetadata(Cluster::class),
            $entityManager->getClassMetadata(ClusterMember::class),
        ]);
    }

    /**
     * Builds a query builder stub of the real type whose query returns no rows.
     *
     * @return QueryBuilder The stub that answers every chained call and an empty result
     */
    private function createEmptyResultQueryBuilder(): QueryBuilder
    {
        $query = self::getStubBuilder(Query::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getResult'])
            ->getStub();
        $query->method('getResult')->willReturn([]);

        $queryBuilder = self::createStub(QueryBuilder::class);

        foreach (['select', 'from', 'where', 'andWhere', 'setParameter'] as $method) {
            $queryBuilder->method($method)->willReturnSelf();
        }

        $queryBuilder->method('getQuery')->willReturn($query);

        return $queryBuilder;
    }
}

final readonly class SequenceHybridClusterer implements HybridClustererInterface
{
    /**
     * @param list<ClusterDraft> $drafts
     */
    public function __construct(private array $drafts)
    {
    }

    public function countStrategies(): int
    {
        return count($this->drafts);
    }

    public function build(
        array $items,
        ?callable $onStart,
        ?callable $onDone,
        ?callable $makeProgress = null,
        ?ClusterBuildProgressCallbackInterface $progressCallback = null,
    ): array {
        $total = max(1, count($this->drafts));
        $index = 0;

        foreach ($this->drafts as $draft) {
            ++$index;
            $strategy = $draft->getAlgorithm();

            if ($onStart !== null) {
                $onStart($strategy, $index, $total);
            }

            if ($makeProgress !== null) {
                $progressHandle = $makeProgress($strategy, $index, $total);

                if ($progressHandle instanceof ProgressHandleInterface) {
                    $progressHandle->setDetail('Persisted');
                    $progressHandle->setProgress(1);
                    $progressHandle->finish();
                }
            }

            if ($onDone !== null) {
                $onDone($strategy, $index, $total);
            }
        }

        return $this->drafts;
    }
}

final class PassthroughClusterConsolidator implements ClusterConsolidatorInterface
{
    public function consolidate(array $drafts, ?callable $progress = null): array
    {
        if ($progress !== null) {
            $progress(count($drafts), count($drafts), 'passthrough');
        }

        return $drafts;
    }
}

/**
 * Resolves members through the entity manager, because the persistence service clears
 * the unit of work after each batch and detached media would otherwise be seen as new.
 */
final readonly class EntityManagerMemberMediaLookup implements MemberMediaLookupInterface
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Loads each requested media from the entity manager and keeps the order of the ids.
     *
     * @param list<int> $ids        The ids of the media to load
     * @param bool      $onlyVideos Whether media that are not videos are left out
     *
     * @return list<Media> The media that exist and match, ids without a match are skipped
     */
    public function findByIds(array $ids, bool $onlyVideos = false): array
    {
        $result = [];

        foreach ($ids as $id) {
            $media = $this->entityManager->find(Media::class, $id);

            if (!$media instanceof Media) {
                continue;
            }

            if ($onlyVideos && !$media->isVideo()) {
                continue;
            }

            $result[] = $media;
        }

        return $result;
    }
}

final class InMemoryMemberMediaLookup implements MemberMediaLookupInterface
{
    /**
     * @var array<int, Media>
     */
    private array $mediaById = [];

    /**
     * @param list<Media> $media
     */
    public function __construct(array $media)
    {
        foreach ($media as $item) {
            $id = $item->getId();

            if ($id === null) {
                throw new LogicException('The media fixture has no identifier.');
            }

            $this->mediaById[$id] = $item;
        }
    }

    /**
     * @return list<Media>
     */
    public function findByIds(array $ids, bool $onlyVideos = false): array
    {
        $result = [];

        foreach ($ids as $id) {
            $media = $this->mediaById[$id] ?? null;

            if (!$media instanceof Media) {
                continue;
            }

            if ($onlyVideos && !$media->isVideo()) {
                continue;
            }

            $result[] = $media;
        }

        return $result;
    }
}

final class FailingAfterFirstClusterMemberSelector implements ClusterMemberSelectorInterface
{
    private int $calls = 0;

    public function select(string $algorithm, array $memberIds, ?MemberSelectionContext $context = null): MemberSelectionResult
    {
        ++$this->calls;

        if ($this->calls > 1) {
            throw new RuntimeException('Simulated abort while curating');
        }

        return new MemberSelectionResult($memberIds, ['selector' => 'fail-after-first']);
    }
}

final class IdentityClusterMemberSelector implements ClusterMemberSelectorInterface
{
    public function select(string $algorithm, array $memberIds, ?MemberSelectionContext $context = null): MemberSelectionResult
    {
        return new MemberSelectionResult($memberIds, ['selector' => 'identity']);
    }
}

final class FirstCoverPicker implements CoverPickerInterface
{
    public function pickCover(array $members, array $clusterParams): ?Media
    {
        return $members[0] ?? null;
    }
}

final class NullCoverPicker implements CoverPickerInterface
{
    public function pickCover(array $members, array $clusterParams): ?Media
    {
        return null;
    }
}
