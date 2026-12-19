<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Service\Metadata;

use MagicSunday\Memories\Entity\Media;

use function preg_split;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;

/**
 * Adds path tokens and filename-based hint.
 */
final class FilenameKeywordExtractor implements SingleMetadataExtractorInterface
{
    public function supports(string $filepath, Media $media): bool
    {
        return true;
    }

    public function extract(string $filepath, Media $media): Media
    {
        $tokens = $this->tokenizePath($filepath);

        $bag = $media->getFeatureBag();
        $bag->setFilePathTokens($tokens);

        $hint = $this->hintFromTokens($tokens);
        $bag->setFileNameHint($hint);

        if ($hint === 'pano') {
            $media->setIsPanorama(true);
        }

        $media->setFeatureBag($bag);

        return $media;
    }

    /** @return list<string> */
    private function tokenizePath(string $path): array
    {
        $lower  = strtolower($path);
        $delims = ['/', '\\', '-', '_', '.', ' '];
        $tmp    = str_replace($delims, ' ', $lower);
        $parts  = preg_split('~\s+~', $tmp);

        if ($parts === false) {
            $parts = [];
        }

        /** @var list<string> $out */
        $out = [];

        foreach ($parts as $p) {
            if ($p !== '' && strlen($p) <= 64) {
                $out[] = $p;
            }
        }

        return $out;
    }

    /** @param list<string> $tokens */
    private function hintFromTokens(array $tokens): string
    {
        foreach ($tokens as $t) {
            if (str_starts_with($t, 'pano')) {
                return 'pano';
            }

            if (str_starts_with($t, 'img_e')) {
                return 'edited';
            }

            if (str_contains($t, 'timelapse')) {
                return 'timelapse';
            }

            if (str_contains($t, 'slowmo') || str_contains($t, 'slo-mo')) {
                return 'slowmo';
            }
        }

        return 'normal';
    }
}
