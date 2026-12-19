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
use MagicSunday\Memories\Http\Controller\FeedController;
use MagicSunday\Memories\Model\Clusterer\ClusterEntityToDraftMapper;
use MagicSunday\Memories\Repository\ClusterRepository;
use MagicSunday\Memories\Repository\MediaRepository;
use MagicSunday\Memories\Service\Feed\FeedBuilderInterface;
use MagicSunday\Memories\Service\Feed\ThumbnailPathResolver;
use MagicSunday\Memories\Service\Slideshow\SlideshowVideoManagerInterface;
use MagicSunday\Memories\Service\Slideshow\SlideshowVideoStatus;
use MagicSunday\Memories\Service\Thumbnail\ThumbnailServiceInterface;

use function file_put_contents;
use function sys_get_temp_dir;
use function tempnam;

/** Wires real feed-controller defaults around each test's explicit external collaborators. */
trait FeedControllerFixtures
{
    /**
     * @param array<string, mixed> $spaGestures
     * @param array<string, mixed> $spaOffline
     * @param array<string, mixed> $spaAnimations
     *
     * @return array{0: FeedController, 1: string}
     */
    private function createControllerWithDependencies(
        FeedBuilderInterface $feedBuilder,
        ClusterRepository $clusterRepo,
        ClusterEntityToDraftMapper $mapper,
        ThumbnailPathResolver $thumbnailResolver,
        MediaRepository $mediaRepo,
        ThumbnailServiceInterface $thumbnailService,
        SlideshowVideoManagerInterface $slideshowManager,
        EntityManagerInterface $entityManager,
        array $spaGestures = [],
        array $spaOffline = [],
        array $spaAnimations = [],
        int $timelineMonths = 12,
    ): array {
        $storagePath = tempnam(sys_get_temp_dir(), 'prefs');
        self::assertIsString($storagePath);
        file_put_contents($storagePath, '[]');

        $presentation = FeedControllerPresentationFixture::forUnitFeed($storagePath);

        $controller = new FeedController(
            $feedBuilder,
            $clusterRepo,
            $mapper,
            $thumbnailResolver,
            $mediaRepo,
            $thumbnailService,
            $slideshowManager,
            $entityManager,
            $presentation->profiles,
            $presentation->preferences,
            $presentation->storyboards,
            $presentation->notifications,
            $presentation->labels,
            0.35,
            24,
            120,
            8,
            4,
            640,
            320,
            1024,
            2048,
            3.5,
            0.8,
            [],
            null,
            $timelineMonths,
            $spaGestures,
            $spaOffline,
            $spaAnimations,
        );

        return [$controller, $storagePath];
    }

    /** @return array{FeedController, string} */
    private function createControllerWithDefaultAdapters(
        FeedBuilderInterface $feedBuilder,
        ClusterRepository $clusterRepo,
        ClusterEntityToDraftMapper $mapper,
        MediaRepository $mediaRepo,
    ): array {
        return $this->createControllerWithDependencies(
            $feedBuilder,
            $clusterRepo,
            $mapper,
            new ThumbnailPathResolver(),
            $mediaRepo,
            self::createStub(ThumbnailServiceInterface::class),
            self::unavailableSlideshowManager(),
            self::createStub(EntityManagerInterface::class),
        );
    }

    private static function unavailableSlideshowManager(): SlideshowVideoManagerInterface
    {
        $manager = self::createStub(SlideshowVideoManagerInterface::class);
        $manager->method('getStatusForItem')->willReturn(SlideshowVideoStatus::unavailable(4.0));

        return $manager;
    }
}
