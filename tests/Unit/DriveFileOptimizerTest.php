<?php

namespace Tests\Unit;

use Modules\FilesDrive\Services\DriveFileOptimizer;
use Tests\TestCase;

class DriveFileOptimizerTest extends TestCase
{
    private ?string $sourcePath = null;

    protected function tearDown(): void
    {
        if ($this->sourcePath !== null && is_file($this->sourcePath)) {
            unlink($this->sourcePath);
        }

        parent::tearDown();
    }

    public function test_lossless_optimizer_supports_common_pdf_and_image_types(): void
    {
        $optimizer = new DriveFileOptimizer();

        $this->assertTrue($optimizer->supports('application/pdf'));
        $this->assertTrue($optimizer->supports('image/jpeg'));
        $this->assertTrue($optimizer->supports('image/png'));
        $this->assertFalse($optimizer->supports('image/svg+xml'));
    }

    public function test_missing_pdf_optimizer_preserves_source_file(): void
    {
        $this->sourcePath = tempnam(sys_get_temp_dir(), 'drive-pdf-');
        $this->assertNotFalse($this->sourcePath);
        $sourceBytes = "%PDF-1.7\nsource";
        $this->assertSame(strlen($sourceBytes), file_put_contents($this->sourcePath, $sourceBytes));
        config(['filesdrive.optimizer.qpdf' => $this->sourcePath . '.missing']);

        $result = (new DriveFileOptimizer())->optimize(
            $this->sourcePath,
            'application/pdf',
            sys_get_temp_dir()
        );

        $this->assertSame('unavailable', $result['status']);
        $this->assertNull($result['path']);
        $this->assertSame($sourceBytes, file_get_contents($this->sourcePath));
    }

    public function test_digitally_signed_pdf_is_not_rewritten(): void
    {
        $this->sourcePath = tempnam(sys_get_temp_dir(), 'drive-pdf-');
        $this->assertNotFalse($this->sourcePath);
        $sourceBytes = "%PDF-1.7\n/Byte#52ange [0 10 20 30]\n";
        $this->assertSame(strlen($sourceBytes), file_put_contents($this->sourcePath, $sourceBytes));

        $result = (new DriveFileOptimizer())->optimize(
            $this->sourcePath,
            'application/pdf',
            sys_get_temp_dir()
        );

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('digitally signed', $result['message']);
        $this->assertSame($sourceBytes, file_get_contents($this->sourcePath));
    }
}
