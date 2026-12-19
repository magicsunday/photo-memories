<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Command;

use MagicSunday\Memories\Command\IndexCommand;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Service\Indexing\MediaFileLocatorInterface;
use MagicSunday\Memories\Service\Indexing\MediaIngestionPipelineInterface;
use MagicSunday\Memories\Service\Metadata\MetadataQaReportCollector;
use MagicSunday\Memories\Test\Support\ExpectsNoMediaIngestion;
use MagicSunday\Memories\Test\Support\ManagesTestDirectories;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

use function file_put_contents;
use function sys_get_temp_dir;

#[CoversClass(IndexCommand::class)]
final class IndexCommandTest extends TestCase
{
    use ExpectsNoMediaIngestion;

    use ManagesTestDirectories;

    #[Test]
    public function executeFailsWhenPathIsMissing(): void
    {
        [$locator, $pipeline] = $this->expectNoMediaIngestion();

        $qaCollector = new MetadataQaReportCollector();
        $command     = new IndexCommand($locator, $pipeline, $qaCollector, sys_get_temp_dir());
        $tester      = new CommandTester($command);

        $status = $tester->execute([
            'path' => '/does/not/exist',
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Pfad existiert nicht', $tester->getDisplay());
    }

    #[Test]
    public function executeDelegatesToLocatorAndPipeline(): void
    {
        $baseDir = $this->createTempDir('memories-command');
        $fileOne = $baseDir . '/one.jpg';
        $fileTwo = $baseDir . '/two.jpg';
        file_put_contents($fileOne, 'one');
        file_put_contents($fileTwo, 'two');

        $locator = $this->createMock(MediaFileLocatorInterface::class);
        $locator->expects(self::once())
            ->method('locate')
            ->with($baseDir, null)
            ->willReturn([$fileOne, $fileTwo]);

        $processedMedia = new Media($fileOne, 'checksum', 3);

        $pipeline  = $this->createMock(MediaIngestionPipelineInterface::class);
        $callCount = 0;
        $pipeline->expects(self::exactly(2))
            ->method('process')
            ->willReturnCallback(function (string $file, bool $force, bool $dryRun, bool $withThumbnails, bool $strictMime, OutputInterface $output) use (&$callCount, $fileOne, $fileTwo, $processedMedia): ?Media {
                ++$callCount;

                self::assertFalse($force);
                self::assertFalse($dryRun);
                self::assertFalse($withThumbnails);
                self::assertFalse($strictMime);

                if ($callCount === 1) {
                    self::assertSame($fileOne, $file);

                    return $processedMedia;
                }

                if ($callCount === 2) {
                    self::assertSame($fileTwo, $file);

                    return null;
                }

                throw new RuntimeException('Unexpected pipeline invocation.');
            });
        $pipeline->expects(self::once())
            ->method('finalize')
            ->with(false);

        $qaCollector = new MetadataQaReportCollector();
        $command     = new IndexCommand($locator, $pipeline, $qaCollector, $baseDir);
        $tester      = new CommandTester($command);

        $tester->execute([
            'path'          => $baseDir,
            '--no-progress' => true,
        ]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Insgesamt verarbeitete Dateien: 1', $tester->getDisplay());
    }
}
