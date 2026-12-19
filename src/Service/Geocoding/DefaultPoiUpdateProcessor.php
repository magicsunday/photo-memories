<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Service\Geocoding;

use Doctrine\ORM\EntityManagerInterface;
use MagicSunday\Memories\Contract\Monitoring\JobMonitoringEmitterInterface;
use MagicSunday\Memories\Entity\Location;
use MagicSunday\Memories\Support\LocationProgressText;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function is_array;
use function iterator_to_array;

/**
 * Class DefaultPoiUpdateProcessor.
 */
final readonly class DefaultPoiUpdateProcessor implements PoiUpdateProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PoiEnsurerInterface $locationResolver,
        private int $batchSize = 10,
        private ?JobMonitoringEmitterInterface $monitoringEmitter = null,
    ) {
    }

    /**
     * @param iterable<Location> $locations
     */
    public function process(iterable $locations, bool $refreshPois, bool $dryRun, OutputInterface $output): PoiUpdateSummary
    {
        $items = $this->normalizeIterable($locations);
        $count = count($items);

        $progressBar = new ProgressBar($output, $count);
        $progressBar->setFormat('%current%/%max% [%bar%] %percent:3s%% | Dauer: %elapsed:6s% | ETA: %estimated:-6s% | %message%');
        $progressBar->setMessage('Starte …');
        $progressBar->start();

        $processed    = 0;
        $updated      = 0;
        $networkCalls = 0;

        $this->emitMonitoring('geocoding.poi_update', 'started', [
            'total'       => $count,
            'refreshPois' => $refreshPois,
            'dryRun'      => $dryRun,
        ]);

        foreach ($items as $location) {
            $progressBar->setMessage(LocationProgressText::format($location->getDisplayName(), $location->getCity()));

            $beforePois = $location->getPois();

            $this->locationResolver->ensurePois($location, $refreshPois);

            if ($this->locationResolver->consumeLastUsedNetwork()) {
                ++$networkCalls;
            }

            if ($beforePois !== $location->getPois()) {
                ++$updated;
            }

            ++$processed;
            $progressBar->advance();

            if (($processed % $this->batchSize) === 0 && !$dryRun) {
                $this->entityManager->flush();
            }
        }

        if (!$dryRun) {
            $this->entityManager->flush();
        }

        $progressBar->finish();

        $output->writeln('');
        $output->writeln('');

        $summary = new PoiUpdateSummary($processed, $updated, $networkCalls);

        $this->emitMonitoring('geocoding.poi_update', 'finished', [
            'processed'    => $summary->getProcessed(),
            'updated'      => $summary->getUpdated(),
            'networkCalls' => $summary->getNetworkCalls(),
        ]);

        return $summary;
    }

    /**
     * @param iterable<Location> $locations
     *
     * @return list<Location>
     */
    private function normalizeIterable(iterable $locations): array
    {
        if (is_array($locations)) {
            return array_values($locations);
        }

        return iterator_to_array($locations, false);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function emitMonitoring(string $job, string $status, array $context = []): void
    {
        if (!$this->monitoringEmitter instanceof JobMonitoringEmitterInterface) {
            return;
        }

        $this->monitoringEmitter->emit($job, $status, $context);
    }
}
