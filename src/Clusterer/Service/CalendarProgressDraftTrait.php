<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Clusterer\Service;

use MagicSunday\Memories\Service\Clusterer\CalendarClusterDraftTrait;

/**
 * Shares the draft and progress lifecycle for strategies grouped by recurring calendar dates.
 */
trait CalendarProgressDraftTrait
{
    use DefaultClusterProgressTrait;
    use MediaFilterTrait;
    use CalendarClusterDraftTrait;
}
