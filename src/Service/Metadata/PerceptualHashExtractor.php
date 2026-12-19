<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Service\Metadata;

use InvalidArgumentException;
use MagicSunday\Memories\Contract\Metadata\ImageAdapterFactoryInterface;
use MagicSunday\Memories\Contract\Metadata\ImageAdapterInterface;
use MagicSunday\Memories\Contract\Metadata\VideoPosterFrameExtractorInterface;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Support\ImageSampling;
use MagicSunday\Memories\Support\MimeType;

use function acos;
use function array_fill;
use function array_reverse;
use function array_shift;
use function bindec;
use function ceil;
use function cos;
use function count;
use function dechex;
use function floor;
use function hex2bin;
use function is_file;
use function is_string;
use function max;
use function min;
use function sort;
use function sprintf;
use function sqrt;
use function str_pad;
use function str_repeat;
use function strlen;
use function strtolower;
use function substr;
use function unpack;

use const SORT_NUMERIC;

/**
 * Computes perceptual hashes (pHash 128-bit) plus aHash/dHash from a single
 * downsampled grayscale matrix. Uses a numerically stable 2D-DCT and a
 * proper median threshold (excluding DC) for pHash. Supports poster frame
 * extraction for video assets via ffmpeg/ffprobe.
 */
final readonly class PerceptualHashExtractor implements SingleMetadataExtractorInterface
{
    public function __construct(
        private ImageAdapterFactoryInterface $imageAdapters,
        private VideoPosterFrameExtractorInterface $posterFrames,
        private int $dctSampleSize = 32,
        private int $lowFreqSize = 16,
        private int $phashPrefixLength = 16,
    ) {
        if ($this->dctSampleSize < 16 || ($this->dctSampleSize & ($this->dctSampleSize - 1)) !== 0) {
            throw new InvalidArgumentException('dctSampleSize must be a power of two >= 16');
        }

        if ($this->lowFreqSize < 12 || $this->lowFreqSize > $this->dctSampleSize) {
            throw new InvalidArgumentException('lowFreqSize must be in [12..dctSampleSize] for 128-bit pHash');
        }

        if ($this->phashPrefixLength < 0 || $this->phashPrefixLength > 32) {
            throw new InvalidArgumentException('phashPrefixLength must be within [0..32]');
        }
    }

    public function supports(string $filepath, Media $media): bool
    {
        return MimeType::isImageOrVideo($media->getMime()) || $media->isVideo();
    }

    public function extract(string $filepath, Media $media): Media
    {
        $sourcePath = $filepath;
        $posterPath = null;

        if ($media->isVideo() || MimeType::isVideo($media->getMime())) {
            $posterPath = $this->posterFrames->createPosterFrame($filepath);

            if (!is_string($posterPath) || !is_file($posterPath)) {
                return $media;
            }

            $sourcePath = $posterPath;
        } else {
            $resolved = ImageSampling::resolveSource($media->getThumbnails(), $media->getPath());

            if (is_string($resolved)) {
                $sourcePath = $resolved;
            }
        }

        if (!is_file($sourcePath)) {
            $this->posterFrames->cleanupPosterFrame($posterPath);

            return $media;
        }

        try {
            $adapter = $this->imageAdapters->open($sourcePath);

            if (!$adapter instanceof ImageAdapterInterface) {
                return $media;
            }

            $mat = ImageSampling::lumaMatrixFromRgb($adapter->sampleRgb($this->dctSampleSize, $this->dctSampleSize));
            $mat = $this->normalizeOrientation($mat, $media, $adapter->handlesExifOrientation());
            $adapter->destroy();

            [$phashHex, $phash64] = $this->computePhash128($mat, $this->lowFreqSize);

            $media->setAhash($this->computeAhash64($mat));
            $media->setDhash($this->computeDhash64($mat));
            $media->setPhash(strtolower($phashHex));

            if ($this->phashPrefixLength > 0) {
                $media->setPhashPrefix(
                    strtolower(
                        substr(
                            $phashHex,
                            0,
                            $this->phashPrefixLength
                        )
                    )
                );
            } else {
                $media->setPhashPrefix(null);
            }

            $media->setPhash64($phash64);

            return $media;
        } finally {
            $this->posterFrames->cleanupPosterFrame($posterPath);
        }
    }

    /**
     * Convert bitstring to hex with safe padding.
     *
     * @param string   $bits       bit string like "1010..."
     * @param int|null $targetBits if provided, left-pad to this bit length first
     */
    private function bitsToHex(string $bits, ?int $targetBits = null): string
    {
        $len = strlen($bits);

        if ($targetBits !== null && $targetBits > $len) {
            $bits = str_repeat('0', $targetBits - $len) . $bits;
            $len  = $targetBits;
        }

        // pad to nibble boundary
        $padBits = (4 - ($len % 4)) % 4;

        if ($padBits > 0) {
            $bits = str_repeat('0', $padBits) . $bits;
            $len += $padBits;
        }

        $hex = '';

        for ($i = 0; $i < $len; $i += 4) {
            $chunk = substr($bits, $i, 4);
            $hex .= dechex((int) bindec($chunk));
        }

        return $hex;
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function normalizeOrientation(array $matrix, Media $media, bool $adapterAutoOriented): array
    {
        if (!$media->isVideo() && !MimeType::isVideo($media->getMime()) && $media->needsRotation() && !$adapterAutoOriented) {
            $matrix = $this->applyExifOrientationMatrix($matrix, $media->getOrientation());
        }

        if ($media->isVideo() || MimeType::isVideo($media->getMime())) {
            return $this->applyVideoRotationMatrix($matrix, $media->getVideoRotationDeg());
        }

        return $matrix;
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function applyExifOrientationMatrix(array $matrix, ?int $orientation): array
    {
        if ($orientation === null || $orientation === 1) {
            return $matrix;
        }

        return match ($orientation) {
            2       => $this->flipMatrixHorizontal($matrix),
            3       => $this->rotateMatrix180($matrix),
            4       => $this->flipMatrixVertical($matrix),
            5       => $this->rotateMatrixCounterClockwise($this->flipMatrixHorizontal($matrix)),
            6       => $this->rotateMatrixClockwise($matrix),
            7       => $this->rotateMatrixClockwise($this->flipMatrixHorizontal($matrix)),
            8       => $this->rotateMatrixCounterClockwise($matrix),
            default => $matrix,
        };
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function applyVideoRotationMatrix(array $matrix, ?float $rotationDeg): array
    {
        if ($rotationDeg === null || $rotationDeg === 0.0) {
            return $matrix;
        }

        $steps = (int) round($rotationDeg / 90.0);

        if ($steps === 0) {
            return $matrix;
        }

        $steps %= 4;

        if ($steps < 0) {
            $steps += 4;
        }

        return match ($steps) {
            1       => $this->rotateMatrixClockwise($matrix),
            2       => $this->rotateMatrix180($matrix),
            3       => $this->rotateMatrixCounterClockwise($matrix),
            default => $matrix,
        };
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function rotateMatrixClockwise(array $matrix): array
    {
        $height = count($matrix);

        if ($height === 0) {
            return $matrix;
        }

        $width = count($matrix[0]);

        if ($width === 0) {
            return $matrix;
        }

        $rotated = [];

        for ($x = 0; $x < $width; ++$x) {
            $row = [];

            for ($y = $height - 1; $y >= 0; --$y) {
                $row[] = $matrix[$y][$x];
            }

            $rotated[] = $row;
        }

        return $rotated;
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function rotateMatrixCounterClockwise(array $matrix): array
    {
        $height = count($matrix);

        if ($height === 0) {
            return $matrix;
        }

        $width = count($matrix[0]);

        if ($width === 0) {
            return $matrix;
        }

        $rotated = [];

        for ($x = $width - 1; $x >= 0; --$x) {
            $row = [];

            for ($y = 0; $y < $height; ++$y) {
                $row[] = $matrix[$y][$x];
            }

            $rotated[] = $row;
        }

        return $rotated;
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function rotateMatrix180(array $matrix): array
    {
        $height = count($matrix);

        if ($height === 0) {
            return $matrix;
        }

        $width = count($matrix[0]);

        if ($width === 0) {
            return $matrix;
        }

        $rotated = [];

        for ($y = $height - 1; $y >= 0; --$y) {
            $row = [];

            for ($x = $width - 1; $x >= 0; --$x) {
                $row[] = $matrix[$y][$x];
            }

            $rotated[] = $row;
        }

        return $rotated;
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function flipMatrixHorizontal(array $matrix): array
    {
        $flipped = [];

        foreach ($matrix as $row) {
            $flipped[] = array_reverse($row);
        }

        return $flipped;
    }

    /**
     * @param array<int,array<int,float>> $matrix
     *
     * @return array<int,array<int,float>>
     */
    private function flipMatrixVertical(array $matrix): array
    {
        return array_reverse($matrix);
    }

    /**
     * @param array<int,array<int,float>> $g
     *
     * @return array{0: string, 1: string}
     */
    private function computePhash128(array $g, int $k): array
    {
        $n = count($g);

        if ($n < 1 || $n !== count($g[0])) {
            return ['00000000000000000000000000000000', '0'];
        }

        $blockSize = min($k, $n);

        if ($blockSize < 4) {
            $blockSize = min(4, $n);
        }

        $bitCount = 128;
        $maxBits  = $blockSize * $blockSize;

        if ($maxBits < $bitCount) {
            $bitCount = $maxBits;
        }

        $dct = $this->dct2($g);

        $coeffs   = [];
        $coeffs[] = $dct[0][0];

        for ($i = 0; $i < $blockSize; ++$i) {
            for ($j = 0; $j < $blockSize; ++$j) {
                if ($i === 0 && $j === 0) {
                    continue;
                }

                $coeffs[] = $dct[$i][$j];
            }
        }

        $nonDc = $coeffs;
        array_shift($nonDc);
        sort($nonDc, SORT_NUMERIC);
        $count  = count($nonDc);
        $median = 0.0;

        if ($count > 0) {
            $mid = (int) floor($count / 2);

            if (($count % 2) === 1) {
                $median = $nonDc[$mid];
            } else {
                $a      = ($nonDc[$mid - 1] ?? 0.0);
                $b      = ($nonDc[$mid] ?? 0.0);
                $median = ($a + $b) / 2.0;
            }
        }

        $bits       = '';
        $positions  = $this->zigzagPositions($blockSize);
        $bitCounter = 0;

        foreach ($positions as [$i, $j]) {
            $bits .= ($dct[$i][$j] > $median) ? '1' : '0';
            ++$bitCounter;

            if ($bitCounter >= $bitCount) {
                break;
            }
        }

        if ($bitCounter < $bitCount) {
            $bits = str_pad($bits, $bitCount, '0');
        }

        $hex128 = strtolower($this->bitsToHex($bits, $bitCount));

        $bits64 = substr($bits, 0, 64);

        if (strlen($bits64) < 64) {
            $bits64 = str_pad($bits64, 64, '0');
        }

        $hex64 = strtolower($this->bitsToHex($bits64, 64));
        $bin   = hex2bin($hex64);

        if ($bin === false || strlen($bin) !== 8) {
            return [$hex128, '0'];
        }

        /** @var array{1:int}|false $packed */
        $packed = unpack('J', $bin);
        $value  = $packed[1] ?? 0;

        return [$hex128, sprintf('%u', $value)];
    }

    /**
     * aHash 64-bit on 8x8 average (downscale g to 8x8 by average pooling).
     *
     * @param array<int,array<int,float>> $g
     */
    private function computeAhash64(array $g): string
    {
        $small = $this->resizeMatrixAverage($g, 8, 8);
        $sum   = 0.0;
        $cnt   = 0;

        for ($y = 0; $y < 8; ++$y) {
            for ($x = 0; $x < 8; ++$x) {
                $sum += $small[$y][$x];
                ++$cnt;
            }
        }

        $avg = $sum / (float) $cnt;

        $bits = '';

        for ($y = 0; $y < 8; ++$y) {
            for ($x = 0; $x < 8; ++$x) {
                $bits .= ($small[$y][$x] > $avg) ? '1' : '0';
            }
        }

        return strtolower($this->bitsToHex($bits, 64));
    }

    /**
     * dHash 64-bit (horizontal): 8x9 samples, compare neighbors.
     *
     * @param array<int,array<int,float>> $g
     */
    private function computeDhash64(array $g): string
    {
        $small = $this->resizeMatrixAverage($g, 9, 8); // 9x8 for horizontal diffs
        $bits  = '';

        for ($y = 0; $y < 8; ++$y) {
            for ($x = 0; $x < 8; ++$x) {
                $bits .= ($small[$y][$x] > $small[$y][$x + 1]) ? '1' : '0';
            }
        }

        return strtolower($this->bitsToHex($bits, 64));
    }

    /**
     * Orthonormal DCT-II for an NxN matrix.
     *
     * @param array<int,array<int,float>> $g
     *
     * @return array<int,array<int,float>>
     */
    private function dct2(array $g): array
    {
        $N    = count($g);
        $cosT = $this->cosTable($N);

        $tmp    = array_fill(0, $N, array_fill(0, $N, 0.0));
        $alpha0 = sqrt(1.0 / $N);
        $alpha  = sqrt(2.0 / $N);

        for ($y = 0; $y < $N; ++$y) {
            for ($u = 0; $u < $N; ++$u) {
                $sum = 0.0;

                for ($x = 0; $x < $N; ++$x) {
                    $sum += $g[$y][$x] * $cosT[$u][$x];
                }

                $tmp[$y][$u] = ($u === 0 ? $alpha0 : $alpha) * $sum;
            }
        }

        $out = array_fill(0, $N, array_fill(0, $N, 0.0));

        for ($v = 0; $v < $N; ++$v) {
            for ($u = 0; $u < $N; ++$u) {
                $sum = 0.0;

                for ($y = 0; $y < $N; ++$y) {
                    $sum += $tmp[$y][$u] * $cosT[$v][$y];
                }

                $out[$v][$u] = ($v === 0 ? $alpha0 : $alpha) * $sum;
            }
        }

        return $out;
    }

    /**
     * Cache cosine table cos[(2x+1)uπ/(2N)].
     *
     * @return array<int,array<int,float>>
     */
    private function cosTable(int $N): array
    {
        static $cache = [];
        $key          = (string) $N;

        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $t  = array_fill(0, $N, array_fill(0, $N, 0.0));
        $pi = acos(-1.0);

        for ($u = 0; $u < $N; ++$u) {
            for ($x = 0; $x < $N; ++$x) {
                $t[$u][$x] = cos(($pi / (2.0 * $N)) * (2.0 * $x + 1.0) * $u);
            }
        }

        return $cache[$key] = $t;
    }

    /**
     * Average pooling resize of a matrix to WxH (fast & stable for hashing).
     *
     * @param array<int,array<int,float>> $g
     *
     * @return array<int,array<int,float>>
     */
    private function resizeMatrixAverage(array $g, int $w, int $h): array
    {
        $H = count($g);
        $W = $H > 0 ? count($g[0]) : 0;

        if ($W < 1) {
            return array_fill(0, $h, array_fill(0, $w, 0.0));
        }

        $out = array_fill(0, $h, array_fill(0, $w, 0.0));
        $sx  = $W / $w;
        $sy  = $H / $h;

        for ($yy = 0; $yy < $h; ++$yy) {
            $y0 = (int) floor($yy * $sy);
            $y1 = (int) min($H, ceil(($yy + 1) * $sy));

            for ($xx = 0; $xx < $w; ++$xx) {
                $x0  = (int) floor($xx * $sx);
                $x1  = (int) min($W, ceil(($xx + 1) * $sx));
                $sum = 0.0;
                $cnt = 0;

                for ($y = $y0; $y < $y1; ++$y) {
                    for ($x = $x0; $x < $x1; ++$x) {
                        $sum += $g[$y][$x];
                        ++$cnt;
                    }
                }

                $out[$yy][$xx] = $cnt > 0 ? ($sum / (float) $cnt) : 0.0;
            }
        }

        return $out;
    }

    /**
     * @return array<int,array{0:int,1:int}>
     */
    private function zigzagPositions(int $size): array
    {
        $positions = [];
        $maxIndex  = $size - 1;

        for ($sum = 0; $sum <= 2 * $maxIndex; ++$sum) {
            $minRow = max(0, $sum - $maxIndex);
            $maxRow = min($sum, $maxIndex);

            if (($sum % 2) === 0) {
                for ($row = $maxRow; $row >= $minRow; --$row) {
                    $col         = $sum - $row;
                    $positions[] = [$row, $col];
                }
            } else {
                for ($row = $minRow; $row <= $maxRow; ++$row) {
                    $col         = $sum - $row;
                    $positions[] = [$row, $col];
                }
            }
        }

        return $positions;
    }
}
