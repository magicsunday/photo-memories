<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Service\Slideshow\Fixture;

use function file_get_contents;
use function file_put_contents;
use function fwrite;
use function is_file;
use function is_string;
use function json_decode;
use function unlink;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const LOCK_EX;

/** Simulate both slideshow:generate subprocess variants without a video encoder. */
function runSlideshowFixture(?string $jobFile, string $videoContent, int $delayMicroseconds): int
{
    if ($jobFile === null || $jobFile === '') {
        fwrite(STDERR, "Missing job file argument\n");

        return 1;
    }

    if (!is_file($jobFile)) {
        fwrite(STDERR, "Job file not found\n");

        return 1;
    }

    $payload = json_decode((string) file_get_contents($jobFile), true, 512, JSON_THROW_ON_ERROR);

    $outputPath = $payload['output'] ?? null;
    $lockPath   = $payload['lock'] ?? null;

    if ($delayMicroseconds > 0) {
        usleep($delayMicroseconds);
    }

    if (is_string($outputPath) && $outputPath !== '') {
        file_put_contents($outputPath, $videoContent, LOCK_EX);
    }

    if (is_string($lockPath) && $lockPath !== '' && is_file($lockPath)) {
        unlink($lockPath);
    }

    if (is_file($jobFile)) {
        unlink($jobFile);
    }

    return 0;
}
