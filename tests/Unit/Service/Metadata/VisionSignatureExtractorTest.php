<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Test\Unit\Service\Metadata;

use MagicSunday\Memories\Adapter\Metadata\FfmpegVideoPosterFrameExtractor;
use MagicSunday\Memories\Adapter\Metadata\PreferredImageAdapterFactory;
use MagicSunday\Memories\Entity\Media;
use MagicSunday\Memories\Service\Metadata\Quality\MediaQualityAggregator;
use MagicSunday\Memories\Service\Metadata\VisionSignatureExtractor;
use MagicSunday\Memories\Test\Support\GdColorAllocationTrait;
use MagicSunday\Memories\Test\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\Process\Process;
use Throwable;

use function file_put_contents;
use function filesize;
use function imagecreatetruecolor;
use function imagefilledrectangle;
use function imagepng;
use function is_file;
use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

#[CoversClass(VisionSignatureExtractor::class)]
final class VisionSignatureExtractorTest extends TestCase
{
    use GdColorAllocationTrait;

    #[Test]
    public function motionBlurScorePrefersSharpPatterns(): void
    {
        $extractor = new VisionSignatureExtractor(new PreferredImageAdapterFactory(), new FfmpegVideoPosterFrameExtractor(), new MediaQualityAggregator(), 32);

        $reflection = new ReflectionClass($extractor);
        $method     = $reflection->getMethod('motionBlurScore');

        $sharpMatrix   = $this->createCheckerboardMatrix(32, 32, 2);
        $blurredMatrix = $this->applyGaussianBlur($sharpMatrix, 6);

        $sharpScore   = $method->invoke($extractor, $sharpMatrix);
        $blurredScore = $method->invoke($extractor, $blurredMatrix);

        self::assertIsFloat($sharpScore);
        self::assertIsFloat($blurredScore);
        self::assertGreaterThan($blurredScore, $sharpScore);
        self::assertGreaterThan(0.5, $sharpScore);
        self::assertLessThan(0.85, $blurredScore);
        self::assertGreaterThan(0.2, $sharpScore - $blurredScore);
    }

    #[Test]
    public function populatesMissingDimensionsAndAspectFlags(): void
    {
        $imagePath = $this->createImageWithDimensions(2400, 800);

        try {
            $media = $this->makeMedia(
                id: 103,
                path: $imagePath,
                configure: static function (Media $media): void {
                    $media->setMime('image/png');
                },
                size: (int) filesize($imagePath),
            );

            $extractor = new VisionSignatureExtractor(new PreferredImageAdapterFactory(), new FfmpegVideoPosterFrameExtractor(), new MediaQualityAggregator(), 16);
            $extractor->extract($imagePath, $media);

            self::assertSame(2400, $media->getWidth());
            self::assertSame(800, $media->getHeight());
            self::assertFalse($media->isPortrait());
            self::assertTrue($media->isPanorama());
        } finally {
            unlink($imagePath);
        }
    }

    #[Test]
    public function respectsOrientationWhenDerivingPortraitFlag(): void
    {
        $imagePath = $this->createImageWithDimensions(2400, 800);

        try {
            $media = $this->makeMedia(
                id: 104,
                path: $imagePath,
                configure: static function (Media $media): void {
                    $media->setMime('image/png');
                    $media->setOrientation(6);
                },
                size: (int) filesize($imagePath),
            );

            $extractor = new VisionSignatureExtractor(new PreferredImageAdapterFactory(), new FfmpegVideoPosterFrameExtractor(), new MediaQualityAggregator(), 16);
            $extractor->extract($imagePath, $media);

            self::assertTrue($media->isPortrait());
            self::assertFalse($media->isPanorama());
        } finally {
            unlink($imagePath);
        }
    }

    #[Test]
    public function computesClippingForSaturatedImage(): void
    {
        $imagePath = $this->createSaturatedImage();

        try {
            $media = $this->makeMedia(
                id: 101,
                path: $imagePath,
                configure: function (Media $media): void {
                    $media->setMime('image/png');
                    $media->setWidth(4000);
                    $media->setHeight(3000);
                    $media->setIso(100);
                },
                size: (int) filesize($imagePath),
            );

            $extractor = new VisionSignatureExtractor(new PreferredImageAdapterFactory(), new FfmpegVideoPosterFrameExtractor(), new MediaQualityAggregator(), 16);
            $extractor->extract($imagePath, $media);

            self::assertNotNull($media->getQualityClipping());
            self::assertEqualsWithDelta(1.0, $media->getQualityClipping(), 0.0005);
            self::assertTrue($media->isLowQuality());

            $entries = $this->decodeIndexLog($media->getIndexLog());
            self::assertNotSame([], $entries);
            self::assertEqualsWithDelta(1.0, $entries[0]['context']['clipping'] ?? 0.0, 0.0001);
        } finally {
            unlink($imagePath);
        }
    }

    #[Test]
    public function usesPosterFrameForVideo(): void
    {
        $videoBase = tempnam(sys_get_temp_dir(), 'vid_');

        if ($videoBase === false) {
            self::fail('Unable to create temporary video fixture.');
        }

        $videoPath = $videoBase . '.mp4';
        unlink($videoBase);
        file_put_contents($videoPath, 'dummy');

        $ffmpeg  = $this->fixturePath('bin/mock-ffmpeg');
        $ffprobe = $this->fixturePath('bin/mock-ffprobe');

        $this->skipUnlessPosterStubIsExecutable($ffmpeg);

        try {
            $media = $this->makeMedia(
                id: 102,
                path: $videoPath,
                configure: function (Media $media): void {
                    $media->setMime('video/mp4');
                    $media->setIsVideo(true);
                    $media->setWidth(3840);
                    $media->setHeight(2160);
                    $media->setIso(100);
                },
                size: (int) filesize($videoPath),
            );

            $extractor = new VisionSignatureExtractor(
                new PreferredImageAdapterFactory(),
                new FfmpegVideoPosterFrameExtractor($ffmpeg, $ffprobe, 1.0),
                new MediaQualityAggregator(),
                16,
            );

            $extractor->extract($videoPath, $media);

            self::assertNotNull($media->getQualityClipping());
            self::assertEqualsWithDelta(1.0, $media->getQualityClipping(), 0.0005);
            self::assertTrue($media->isLowQuality());

            $entries = $this->decodeIndexLog($media->getIndexLog());
            self::assertNotSame([], $entries);
            self::assertSame('low', $entries[0]['context']['status'] ?? null);
            self::assertEqualsWithDelta(1.0, $entries[0]['context']['clipping'] ?? 0.0, 0.0001);
        } finally {
            unlink($videoPath);
        }
    }

    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private function createImageWithDimensions(int $width, int $height): string
    {
        $base = tempnam(sys_get_temp_dir(), 'img_');

        if ($base === false) {
            self::fail('Unable to create temporary image fixture.');
        }

        $path = $base . '.png';
        unlink($base);

        $image = imagecreatetruecolor($width, $height);
        $color = self::allocateGdColor($image, 64, 128, 192);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $color);

        if (!imagepng($image, $path)) {
            self::fail('Unable to write image fixture.');
        }

        return $path;
    }

    private function createSaturatedImage(): string
    {
        $base = tempnam(sys_get_temp_dir(), 'img_');

        if ($base === false) {
            self::fail('Unable to create temporary image fixture.');
        }

        $path = $base . '.png';
        unlink($base);

        $image = imagecreatetruecolor(8, 8);
        $red   = self::allocateGdColor($image, 255, 0, 0);
        imagefilledrectangle($image, 0, 0, 7, 7, $red);

        if (!imagepng($image, $path)) {
            self::fail('Unable to write saturated image fixture.');
        }

        return $path;
    }

    /**
     * @return array<int, array<int, float>>
     */
    private function createCheckerboardMatrix(int $width, int $height, int $blockSize): array
    {
        $matrix = [];

        for ($y = 0; $y < $height; ++$y) {
            $row = [];

            for ($x = 0; $x < $width; ++$x) {
                $tileX = (int) ($x / $blockSize);
                $tileY = (int) ($y / $blockSize);
                $row[] = (($tileX + $tileY) % 2 === 0) ? 255.0 : 0.0;
            }

            $matrix[] = $row;
        }

        return $matrix;
    }

    /**
     * @param array<int, array<int, float>> $matrix
     *
     * @return array<int, array<int, float>>
     */
    private function applyGaussianBlur(array $matrix, int $iterations = 3): array
    {
        $height = count($matrix);
        $width  = $height > 0 ? count($matrix[0]) : 0;

        $kernel = [
            [1.0, 2.0, 1.0],
            [2.0, 4.0, 2.0],
            [1.0, 2.0, 1.0],
        ];

        for ($i = 0; $i < $iterations; ++$i) {
            $result = [];

            for ($y = 0; $y < $height; ++$y) {
                $row = [];

                for ($x = 0; $x < $width; ++$x) {
                    $weightedSum = 0.0;
                    $weightTotal = 0.0;

                    for ($ky = -1; $ky <= 1; ++$ky) {
                        $sampleY = $y + $ky;

                        if ($sampleY < 0) {
                            continue;
                        }

                        if ($sampleY >= $height) {
                            continue;
                        }

                        for ($kx = -1; $kx <= 1; ++$kx) {
                            $sampleX = $x + $kx;

                            if ($sampleX < 0) {
                                continue;
                            }

                            if ($sampleX >= $width) {
                                continue;
                            }

                            $kernelValue = $kernel[$ky + 1][$kx + 1];
                            $weightedSum += $matrix[$sampleY][$sampleX] * $kernelValue;
                            $weightTotal += $kernelValue;
                        }
                    }

                    $row[] = $weightTotal <= 0.0 ? $matrix[$y][$x] : $weightedSum / $weightTotal;
                }

                $result[] = $row;
            }

            $matrix = $result;
        }

        return $matrix;
    }

    /**
     * Skips the test unless the mock ffmpeg poster stub can actually emit a JPEG
     * in this environment.
     *
     * The stub uses a "#!/usr/bin/env php" shebang; when that interpreter has no
     * GD extension (for instance under a hardened CLI that disables ini loading)
     * it cannot produce a poster frame and the extractor legitimately yields no
     * signature. That is an environment limitation, not a regression, so the test
     * is skipped rather than failed. Environments with a GD-capable interpreter
     * run the assertions normally.
     *
     * @param string $ffmpeg Absolute path to the mock ffmpeg stub
     */
    private function skipUnlessPosterStubIsExecutable(string $ffmpeg): void
    {
        $probe = tempnam(sys_get_temp_dir(), 'poster_probe_');

        if ($probe === false) {
            self::markTestSkipped('Unable to create a poster-frame probe file.');
        }

        $posterProbe = $probe . '.jpg';
        unlink($probe);

        $process = new Process([$ffmpeg, $posterProbe]);

        try {
            $process->run();
        } catch (Throwable $throwable) {
            self::markTestSkipped(sprintf(
                'The poster-frame ffmpeg stub cannot be executed here: %s',
                $throwable->getMessage(),
            ));
        }

        $produced = $process->isSuccessful() && is_file($posterProbe);

        if (is_file($posterProbe)) {
            unlink($posterProbe);
        }

        if (!$produced) {
            self::markTestSkipped(
                'The poster-frame ffmpeg stub is unavailable in this environment '
                . '(its "#!/usr/bin/env php" interpreter cannot emit a JPEG, e.g. the GD extension is disabled).'
            );
        }
    }
}
