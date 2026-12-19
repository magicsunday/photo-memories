<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use MagicSunday\Memories\Contract\Hash\FastHashGeneratorInterface;
use MagicSunday\Memories\Entity\Media;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Shared expectations for the ingestion duplicate lookup protocol.
 */
trait MediaLookupExpectationsTrait
{
    /** @return EntityRepository<Media>&MockObject */
    private function mockMediaRepository(): EntityRepository&MockObject
    {
        /** @var EntityRepository<Media>&MockObject $repository */
        $repository = $this->getMockBuilder(EntityRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findOneBy'])
            ->getMock();

        return $repository;
    }

    /** @return EntityRepository<Media>&MockObject */
    private function expectMediaFoundByFastHash(string $fastHash, Media $media): EntityRepository&MockObject
    {
        $repository = $this->mockMediaRepository();
        $repository->expects(self::once())
            ->method('findOneBy')
            ->with(['fastChecksumXxhash64' => $fastHash])
            ->willReturn($media);

        return $repository;
    }

    /** @return EntityRepository<Media>&MockObject */
    private function expectNoMediaForHashes(string $fastHash, string $checksum): EntityRepository&MockObject
    {
        $repository = $this->mockMediaRepository();
        $repository->expects(self::exactly(2))
            ->method('findOneBy')
            ->willReturnCallback(static function (array $criteria) use ($fastHash, $checksum): ?Media {
                static $call = 0;
                ++$call;

                if ($call === 1) {
                    self::assertSame(['fastChecksumXxhash64' => $fastHash], $criteria);

                    return null;
                }

                self::assertSame(['checksum' => $checksum], $criteria);

                return null;
            });

        return $repository;
    }

    /** @param EntityRepository<Media> $repository */
    private function expectMediaRepositoryLookup(EntityRepository $repository): EntityManagerInterface&MockObject
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())
            ->method('getRepository')
            ->with(Media::class)
            ->willReturn($repository);

        return $entityManager;
    }

    private function expectFastHashForPath(string $filepath, string $fastHash): FastHashGeneratorInterface&MockObject
    {
        $fastHashGenerator = $this->createMock(FastHashGeneratorInterface::class);
        $fastHashGenerator->expects(self::once())
            ->method('hash')
            ->with($filepath)
            ->willReturn($fastHash);

        return $fastHashGenerator;
    }
}
