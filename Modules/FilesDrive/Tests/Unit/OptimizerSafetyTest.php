<?php

namespace Modules\FilesDrive\Tests\Unit;

use Modules\FilesDrive\Services\DriveFileOptimizer;
use Tests\TestCase;

/** Optimization must never damage an image or hold a request open for too long. */
class OptimizerSafetyTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'filesdrive-'.uniqid();
        mkdir($this->directory);
        config(['filesdrive.optimizer.pngquant' => $this->directory.DIRECTORY_SEPARATOR.'missing']);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory.DIRECTORY_SEPARATOR.'*'));
        rmdir($this->directory);
        parent::tearDown();
    }

    private function file(string $name, string $bytes): string
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.$name;
        file_put_contents($path, $bytes);

        return $path;
    }

    public function test_a_png_keeps_every_pixel_without_pngquant(): void
    {
        $image = imagecreatetruecolor(256, 128);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        for ($x = 0; $x < 256; $x++) {
            for ($y = 0; $y < 128; $y++) {
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $x, $y * 2, 255 - $x, $y));
            }
        }
        $source = $this->directory.DIRECTORY_SEPARATOR.'fade.png';
        imagepng($image, $source, 0);

        $result = (new DriveFileOptimizer)->optimize($source, 'image/png', $this->directory);
        if ($result['status'] === 'unavailable') {
            $this->markTestSkipped('needs optipng');
        }

        $this->assertSame('optimized', $result['status']);
        $this->assertStringContainsString('losslessly', $result['message']);
        $output = imagecreatefrompng($result['path']);
        for ($x = 0; $x < 256; $x += 5) {
            for ($y = 0; $y < 128; $y += 5) {
                $this->assertSame(
                    imagecolorsforindex($image, imagecolorat($image, $x, $y)),
                    imagecolorsforindex($output, imagecolorat($output, $x, $y))
                );
            }
        }
    }

    public function test_animated_images_are_preserved(): void
    {
        $webp = $this->file('a.webp', 'RIFF'.pack('V', 22).'WEBPVP8X'.pack('V', 10).chr(0x02).str_repeat("\0", 9));
        $png = $this->file('a.png', "\x89PNG\r\n\x1a\n".pack('N', 8).'acTL'.str_repeat("\0", 12).'IDAT');

        foreach (['image/webp' => $webp, 'image/png' => $png] as $mimeType => $path) {
            $result = (new DriveFileOptimizer)->optimize($path, $mimeType, $this->directory);

            $this->assertNull($result['path']);
            $this->assertStringContainsString('Animated', $result['message']);
        }
    }

    public function test_a_slow_optimizer_is_stopped_and_the_original_kept(): void
    {
        $windows = PHP_OS_FAMILY === 'Windows';
        $tool = $this->file($windows ? 'slow.cmd' : 'slow.sh', $windows ? "@ping -n 20 127.0.0.1 >nul\r\n" : "#!/bin/sh\nexec sleep 20\n");
        chmod($tool, 0755);
        config(['filesdrive.optimizer.imagemagick' => $tool, 'filesdrive.optimizer.timeout' => 1]);
        $source = $this->file('photo.jpg', 'original');

        $started = microtime(true);
        $result = (new DriveFileOptimizer)->optimize($source, 'image/jpeg', $this->directory);

        $this->assertLessThan(10, microtime(true) - $started);
        $this->assertNull($result['path']);
        $this->assertStringContainsString('took too long', $result['message']);
        $this->assertSame('original', file_get_contents($source));
    }
}
