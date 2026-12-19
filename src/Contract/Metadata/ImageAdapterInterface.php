<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Contract\Metadata;

/**
 * Lightweight image adapter abstraction for pixel access and resizing.
 */
interface ImageAdapterInterface
{
    public function getWidth(): int;

    public function getHeight(): int;

    /**
     * Samples resized RGB pixels in row-major order, with channels in [0..255].
     *
     * @return array<int, array<int, array{0: float, 1: float, 2: float}>>
     */
    public function sampleRgb(int $w, int $h): array;

    /**
     * Whether this backend owns EXIF orientation, so callers must not apply it again.
     */
    public function handlesExifOrientation(): bool;

    /**
     * Luma in the range [0..255].
     */
    public function getLuma(int $x, int $y): float;

    /**
     * Return a resized copy (does not mutate the original).
     */
    public function resize(int $targetWidth, int $targetHeight): ImageAdapterInterface;

    /**
     * Free underlying resources.
     */
    public function destroy(): void;
}
