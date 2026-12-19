<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract\Metadata;

use MagicSunday\Memories\Contract\PerceptualHashCandidateLookupInterface;
use MagicSunday\Memories\Entity\Media;

/**
 * Provides counterpart candidates for Apple and heuristic live photo pairing.
 */
interface LivePairCandidateLookupInterface extends PerceptualHashCandidateLookupInterface
{
    public function findLivePairCandidate(string $checksum, string $path): ?Media;
}
