<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Support\Fixtures;

use PHPUnit\Framework\Assert;
use Symfony\Component\Process\Process;
use Throwable;

use function is_file;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Checks whether the fixture's PHP shebang interpreter can emit a JPEG with GD.
 */
final class PosterFrameStubFixture
{
    public static function skipUnlessExecutable(string $ffmpeg): void
    {
        $probe = tempnam(sys_get_temp_dir(), 'poster_probe_');

        if ($probe === false) {
            Assert::markTestSkipped('Unable to create a poster-frame probe file.');
        }

        $posterProbe = $probe . '.jpg';
        unlink($probe);

        $process = new Process([$ffmpeg, $posterProbe]);

        try {
            $process->run();
        } catch (Throwable $throwable) {
            Assert::markTestSkipped(sprintf(
                'The poster-frame ffmpeg stub cannot be executed here: %s',
                $throwable->getMessage(),
            ));
        }

        $produced = $process->isSuccessful() && is_file($posterProbe);

        if (is_file($posterProbe)) {
            unlink($posterProbe);
        }

        if (!$produced) {
            Assert::markTestSkipped(
                'The poster-frame ffmpeg stub is unavailable in this environment '
                . '(its "#!/usr/bin/env php" interpreter cannot emit a JPEG, e.g. the GD extension is disabled).'
            );
        }
    }
}
