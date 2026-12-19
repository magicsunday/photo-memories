<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Command;

use MagicSunday\Memories\Service\Metadata\MetadataFeatureVersion;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;

use function sprintf;

/**
 * Consistent CLI reporting for the stand-alone index and the curation pipeline.
 */
final class IndexingConsole
{
    public static function reportFeatureVersion(OutputInterface $output): void
    {
        $output->writeln(sprintf('Metadaten-Feature-Version: <info>%d</info>', MetadataFeatureVersion::CURRENT));
    }

    public static function startProgress(OutputInterface $output, int $total): ProgressBar
    {
        $progress = new ProgressBar($output, $total);
        $progress->setFormat('%current%/%max% [%bar%] %percent:3s%% | Dauer: %elapsed:6s% | ETA: %estimated:-6s% | Datei: %filename%');
        $progress->setMessage('', 'filename');
        $progress->start();

        return $progress;
    }
}
