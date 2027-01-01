<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\WhosWhoController;
use Tests\TestCase;

/**
 * Who's Who PDF/print export embeds each student's photo from disk.
 *
 * student_master.photo_path holds only a file name inside storage/app/public/form-uploads/photo
 * (the folder build_student_photo_url() serves), and the export used to look only at
 * storage/app/public/<name> — so no exported card ever had a photo.
 *
 * Run with:  php vendor/bin/phpunit tests/Feature/WhosWhoPhotoExportTest.php
 */
class WhosWhoPhotoExportTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();

        $dir = storage_path('app/public/form-uploads/photo');
        if (! is_dir($dir) || ! is_writable($dir)) {
            $this->markTestSkipped('form-uploads/photo is not writable here.');
        }
        $this->file = 'zz_whoswho_export_test.png';
        // 1x1 transparent PNG
        file_put_contents($dir.'/'.$this->file, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
        ));
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('app/public/form-uploads/photo/'.$this->file));
        parent::tearDown();
    }

    private function resolve(?string $photoPath): ?string
    {
        $m = new \ReflectionMethod(WhosWhoController::class, 'resolveStudentPhotoDataUri');
        $m->setAccessible(true);

        return $m->invoke(app(WhosWhoController::class), $photoPath);
    }

    public function test_a_photo_in_the_student_photo_folder_is_embedded(): void
    {
        $uri = $this->resolve($this->file);

        $this->assertNotNull($uri, 'The export must find photos where the page serves them from.');
        $this->assertStringStartsWith('data:image/png;base64,', $uri);
    }

    public function test_a_path_that_climbs_out_of_storage_is_refused(): void
    {
        $this->assertNull($this->resolve('../../../.env'));
        $this->assertNull($this->resolve('../form-uploads/photo/'.$this->file));
    }

    public function test_empty_or_missing_photo_gives_no_image(): void
    {
        $this->assertNull($this->resolve(null));
        $this->assertNull($this->resolve(''));
        $this->assertNull($this->resolve('zz_does_not_exist.jpg'));
    }
}
