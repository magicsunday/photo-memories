<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Service\Indexing\Stage;

use DateTimeImmutable;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Model\Indexing\MediaIngestionContext;
use MagicSunday\Memories\Service\Indexing\Stage\MetadataStage;
use MagicSunday\Memories\Service\Metadata\MetadataFeatureVersion;
use MagicSunday\Memories\Service\Metadata\SingleMetadataExtractorInterface;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(MetadataStage::class)]
final class MetadataStageTest extends TestCase
{
    #[Test]
    public function processUpdatesMetadataOnSuccess(): void
    {
        $media = $this->makeMedia(
            id: 42,
            path: '/library/image.jpg',
        );
        $media->setIndexLog('stale entry');

        $exif = $this->createMock(SingleMetadataExtractorInterface::class);
        $exif->expects(self::once())
            ->method('supports')
            ->with('/library/image.jpg', $media)
            ->willReturn(true);
        $exif->expects(self::once())
            ->method('extract')
            ->with('/library/image.jpg', $media)
            ->willReturnCallback(static fn (string $file, Media $entity): Media => $entity);

        $stage  = $this->stageWithOnlyPrimaryExtractor($exif);
        $output = new BufferedOutput();

        $context = $this->createContext($media, $output);

        $result = $stage->process($context);

        $this->assertIndexedWithoutWarnings($media, $result);
    }

    #[Test]
    public function processLogsFailureWhenExtractorThrows(): void
    {
        $media = $this->makeMedia(
            id: 7,
            path: '/library/broken.jpg',
        );

        $extractor = $this->createMock(SingleMetadataExtractorInterface::class);
        $extractor->expects(self::once())
            ->method('supports')
            ->with('/library/broken.jpg', $media)
            ->willReturn(true);
        $extractor->expects(self::once())
            ->method('extract')
            ->willThrowException(new RuntimeException('boom'));

        $xmp             = $this->createUnusedExtractor();
        $fileStat        = $this->createUnusedExtractor();
        $filenameKeyword = $this->createUnusedExtractor();
        $appleHeuristics = $this->createUnusedExtractor();
        $ffprobe         = $this->createUnusedExtractor();

        $stage  = new MetadataStage($extractor, $xmp, $fileStat, $filenameKeyword, $appleHeuristics, $ffprobe);
        $output = new BufferedOutput();

        $context = $this->createContext($media, $output);

        $result = $stage->process($context);

        self::assertSame($media, $result->getMedia());
        self::assertSame(MetadataFeatureVersion::PIPELINE_VERSION, $media->getFeatureVersion());
        self::assertInstanceOf(DateTimeImmutable::class, $media->getIndexedAt());

        $log = $media->getIndexLog();
        self::assertIsString($log);
        self::assertSame('RuntimeException: boom', $log);

        $buffer = $output->fetch();
        self::assertStringContainsString('Metadata extraction failed for /library/broken.jpg: boom', $buffer);
    }

    #[Test]
    public function processSkipsWhenFeatureVersionMatchesAndNotForced(): void
    {
        $media = $this->makeMedia(
            id: 17,
            path: '/library/already-indexed.jpg',
        );
        $indexedAt = new DateTimeImmutable('-1 day');
        $media->setIndexedAt($indexedAt);
        $media->setFeatureVersion(MetadataFeatureVersion::PIPELINE_VERSION);
        $media->setIndexLog('keep this');

        $extractors = [
            $this->createUnusedExtractor(),
            $this->createUnusedExtractor(),
            $this->createUnusedExtractor(),
            $this->createUnusedExtractor(),
            $this->createUnusedExtractor(),
            $this->createUnusedExtractor(),
        ];

        $stage  = new MetadataStage(...$extractors);
        $output = new BufferedOutput();

        $context = $this->createContext($media, $output);

        $result = $stage->process($context);

        self::assertSame($media, $result->getMedia());
        self::assertSame($indexedAt, $media->getIndexedAt());
        self::assertSame('keep this', $media->getIndexLog());
    }

    #[Test]
    public function processRunsExtractorsWhenForceFlagSet(): void
    {
        $media = $this->makeMedia(
            id: 21,
            path: '/library/force.jpg',
        );
        $previousIndexedAt = new DateTimeImmutable('-2 days');
        $media->setIndexedAt($previousIndexedAt);
        $media->setFeatureVersion(MetadataFeatureVersion::PIPELINE_VERSION);
        $media->setIndexLog('stale warning');

        $extractor = $this->createMock(SingleMetadataExtractorInterface::class);
        $extractor->expects(self::once())
            ->method('supports')
            ->with('/library/force.jpg', $media)
            ->willReturn(true);
        $extractor->expects(self::once())
            ->method('extract')
            ->willReturnCallback(static fn (string $file, Media $entity): Media => $entity);

        $stage  = $this->stageWithOnlyPrimaryExtractor($extractor);
        $output = new BufferedOutput();

        $context = $this->createContext($media, $output, force: true);

        $result = $stage->process($context);

        self::assertSame($media, $result->getMedia());
        self::assertSame(MetadataFeatureVersion::PIPELINE_VERSION, $media->getFeatureVersion());
        $indexedAt = $media->getIndexedAt();
        self::assertInstanceOf(DateTimeImmutable::class, $indexedAt);
        self::assertNotSame($previousIndexedAt, $indexedAt);
        self::assertNull($media->getIndexLog());
    }

    #[Test]
    public function processNormalizesEmptyLogToNull(): void
    {
        $media = $this->makeMedia(
            id: 32,
            path: '/library/warn.jpg',
        );

        $extractor = $this->createMock(SingleMetadataExtractorInterface::class);
        $extractor->expects(self::once())
            ->method('supports')
            ->with('/library/warn.jpg', $media)
            ->willReturn(true);
        $extractor->expects(self::once())
            ->method('extract')
            ->willReturnCallback(static function (string $file, Media $entity): Media {
                $entity->setIndexLog('');

                return $entity;
            });

        $stage  = $this->stageWithOnlyPrimaryExtractor($extractor);
        $output = new BufferedOutput();

        $context = $this->createContext($media, $output);

        $result = $stage->process($context);

        $this->assertIndexedWithoutWarnings($media, $result);
    }

    private function stageWithOnlyPrimaryExtractor(SingleMetadataExtractorInterface $primary): MetadataStage
    {
        return new MetadataStage(
            $primary,
            $this->createRejectingExtractor(),
            $this->createRejectingExtractor(),
            $this->createRejectingExtractor(),
            $this->createRejectingExtractor(),
            $this->createRejectingExtractor(),
        );
    }

    private function createContext(Media $media, BufferedOutput $output, bool $force = false): MediaIngestionContext
    {
        return MediaIngestionContext::create($media->getPath(), $force, false, false, false, $output)->withMedia($media);
    }

    private function assertIndexedWithoutWarnings(Media $media, MediaIngestionContext $result): void
    {
        self::assertSame($media, $result->getMedia());
        self::assertSame(MetadataFeatureVersion::PIPELINE_VERSION, $media->getFeatureVersion());
        self::assertInstanceOf(DateTimeImmutable::class, $media->getIndexedAt());
        self::assertNull($media->getIndexLog());
    }

    private function createRejectingExtractor(): SingleMetadataExtractorInterface
    {
        $mock = $this->createMock(SingleMetadataExtractorInterface::class);
        $mock->expects(self::once())
            ->method('supports')
            ->willReturn(false);
        $mock->expects(self::never())
            ->method('extract');

        return $mock;
    }

    private function createUnusedExtractor(): SingleMetadataExtractorInterface
    {
        $mock = $this->createMock(SingleMetadataExtractorInterface::class);
        $mock->expects(self::never())
            ->method('supports');
        $mock->expects(self::never())
            ->method('extract');

        return $mock;
    }
}
