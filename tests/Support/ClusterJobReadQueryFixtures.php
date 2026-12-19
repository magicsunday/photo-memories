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
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use MagicSunday\Memories\Entity\Media;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;

use function count;

/**
 * Test doubles for the runner's count-then-load media query protocol.
 */
trait ClusterJobReadQueryFixtures
{
    /** @param list<Media>|null $media Null means no media and the load query must not execute. */
    private function createMediaReadEntityManager(?array $media = null): EntityManagerInterface&MockObject
    {
        $countBuilder = $this->createReadQueryBuilderStub(['select', 'from', 'andWhere', 'setParameter']);
        $countQuery   = $this->getMockBuilder(Query::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSingleScalarResult'])
            ->getMock();
        $countQuery->expects(self::once())->method('getSingleScalarResult')->willReturn((string) count($media ?? []));
        $countBuilder->method('getQuery')->willReturn($countQuery);

        $listMethods = ['select', 'from', 'orderBy', 'addOrderBy', 'andWhere', 'setParameter', 'setMaxResults'];

        if ($media === null) {
            $listBuilder = $this->getMockBuilder(QueryBuilder::class)
                ->disableOriginalConstructor()
                ->onlyMethods([...$listMethods, 'getQuery'])
                ->getMock();

            foreach ($listMethods as $method) {
                $listBuilder->method($method)->willReturnSelf();
            }

            $listBuilder->expects(self::never())->method('getQuery');
        } else {
            $listBuilder = $this->createReadQueryBuilderStub($listMethods);
            $listQuery   = $this->getMockBuilder(Query::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['toIterable'])
                ->getMock();
            $listQuery->expects(self::once())->method('toIterable')->willReturn($media);
            $listBuilder->method('getQuery')->willReturn($listQuery);
        }

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(2))
            ->method('createQueryBuilder')
            ->willReturnOnConsecutiveCalls($countBuilder, $listBuilder);

        return $entityManager;
    }

    /** @param list<non-empty-string> $methods */
    private function createReadQueryBuilderStub(array $methods): QueryBuilder&Stub
    {
        $builder = self::getStubBuilder(QueryBuilder::class)
            ->disableOriginalConstructor()
            ->onlyMethods([...$methods, 'getQuery'])
            ->getStub();

        foreach ($methods as $method) {
            $builder->method($method)->willReturnSelf();
        }

        return $builder;
    }
}
