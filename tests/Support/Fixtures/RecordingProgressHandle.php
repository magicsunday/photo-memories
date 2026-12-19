<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use MagicSunday\Memories\Contract\Clusterer\ProgressHandleInterface;
use RuntimeException;

/** Records the lifecycle and progress events reported for one strategy. */
final class RecordingProgressHandle implements ProgressHandleInterface
{
    /** @var list<array{0: string, 1?: mixed}> */
    public array $events = [];

    public function advance(int $step = 1): void
    {
        $this->events[] = ['advance', $step];
    }

    public function setPhase(?string $message): void
    {
        $this->events[] = ['phase', $message];
    }

    public function setDetail(?string $message): void
    {
        $this->events[] = ['detail', $message];
    }

    public function setRate(?string $message): void
    {
        $this->events[] = ['rate', $message];
    }

    public function setProgress(int $current): void
    {
        $this->events[] = ['progress', $current];
    }

    public function setMax(int $max): void
    {
        $this->events[] = ['max', $max];
    }

    public function createChildHandle(string $sectionTitle, string $headline, int $max): ProgressHandleInterface
    {
        throw new RuntimeException('Child handle not expected in test');
    }

    public function finish(): void
    {
        $this->events[] = ['finish'];
    }
}
