<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract\Feed;

use MagicSunday\Memories\Model\Feed\FeedExportRequest;
use MagicSunday\Memories\Model\Feed\FeedExportResult;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Interface FeedExportServiceInterface.
 */
interface FeedExportServiceInterface
{
    public function export(FeedExportRequest $request, SymfonyStyle $io): FeedExportResult;
}
