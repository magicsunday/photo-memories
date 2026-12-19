<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use MagicSunday\Memories\Contract\MemberMediaLookupInterface;
use MagicSunday\Memories\Entity\Media;

/** Returns the available fixture media in the same order as the requested IDs. */
final readonly class FixtureMemberMediaLookup implements MemberMediaLookupInterface
{
    /** @param list<Media> $media */
    public function __construct(private array $media)
    {
    }

    /** @return list<Media> */
    public function findByIds(array $ids, bool $onlyVideos = false): array
    {
        $mediaById = [];

        foreach ($this->media as $item) {
            $id = $item->getId();

            if ($id !== null) {
                $mediaById[$id] = $item;
            }
        }

        $found = [];

        foreach ($ids as $id) {
            if (isset($mediaById[$id])) {
                $found[] = $mediaById[$id];
            }
        }

        return $found;
    }
}
