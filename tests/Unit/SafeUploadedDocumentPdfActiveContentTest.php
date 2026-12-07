<?php

namespace Tests\Unit;

use App\Rules\SafeUploadedDocument;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

/**
 * The PDF active-content scan must (a) still reject every malicious-PDF variant the
 * VAPT "malicious PDF upload" point covers, and (b) not reject genuine scanned
 * documents whose image bytes happen to contain "/JS" — a raw substring scan did,
 * for roughly half of all multi-megabyte scans.
 */
class SafeUploadedDocumentPdfActiveContentTest extends TestCase
{
    private const HDR = "%PDF-1.7\n";

    /** @var list<string> */
    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    private function passes(string $bytes): bool
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $bytes);
        $this->tmp[] = $path;

        $file = new UploadedFile($path, 'document.pdf', 'application/pdf', null, true);

        return (new SafeUploadedDocument(['pdf']))->passes('file', $file);
    }

    private static function stream(string $dict, string $body): string
    {
        return "3 0 obj << {$dict} >>\nstream\n{$body}\nendstream\nendobj\n";
    }

    public function maliciousPdfs(): array
    {
        $objStm = gzcompress('2 0 << /S /JavaScript /JS (app.alert(1)) >>');

        return [
            'tester xss1.pdf shape: OpenAction JavaScript' => [self::HDR . "1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF"],
            '/JS spelled with #xx escape'                 => [self::HDR . "1 0 obj << /S /JavaScr#69pt /J#53 (app.alert(1)) >> endobj\n"],
            'Launch action'                                => [self::HDR . "1 0 obj << /S /Launch /F (cmd.exe) >> endobj\n"],
            'EmbeddedFile'                                 => [self::HDR . "1 0 obj << /Type /EmbeddedFile >> endobj\n"],
            'XFA form'                                     => [self::HDR . "1 0 obj << /AcroForm << /XFA 5 0 R >> >> endobj\n"],
            'JS inside a compressed object stream'         => [self::HDR . self::stream('/Type /ObjStm /N 1 /First 4 /Filter /FlateDecode', $objStm)],
            'object stream mislabelled as an image'        => [self::HDR . self::stream('/Type /ObjStm /Subtype /Image /Filter /FlateDecode', $objStm)],
            // Readers locate an ObjStm via the xref, so /Type can be omitted entirely.
            'untyped object stream labelled as an image'   => [self::HDR . self::stream('/Subtype /Image /N 1 /First 4 /Filter /FlateDecode', $objStm)],
            // A >1 MB stream made the old regex give up, silently skipping every
            // compressed stream — so this JavaScript went undetected.
            'JS in ObjStm behind a 3 MB padding stream'    => [self::HDR
                . "4 0 obj << /Length 3145728 >>\nstream\n" . str_repeat("\0", 3 << 20) . "\nendstream\nendobj\n"
                . "5 0 obj << /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode >>\nstream\n{$objStm}\nendstream\nendobj\n%%EOF"],
        ];
    }

    /**
     * @dataProvider maliciousPdfs
     */
    public function test_malicious_pdf_is_rejected(string $bytes): void
    {
        $this->assertFalse($this->passes($bytes));
    }

    public function genuinePdfs(): array
    {
        // The exact pattern that rejected a real scanned medical certificate: a
        // Flate+DCT page image whose JPEG bytes contain "/JS" followed by noise.
        $scanPage = gzcompress("\xFF\xD8\xFF\xE0 noise /JS\xD2\x90 more /XFA\x01 /JavaScript\xFF\xD9");

        return [
            'Flate+DCT scanned page with /JS in pixels' => [self::HDR . self::stream('/Type /XObject /Subtype /Image /Filter [/FlateDecode /DCTDecode]', $scanPage)],
            'raw DCT image containing "/JS "'          => [self::HDR . self::stream('/Subtype /Image /Filter /DCTDecode', "\xFF\xD8 /JS ( /Launch \xFF\xD9")],
            'names that only start with a marker'      => [self::HDR . "1 0 obj << /JSON 1 /XFAData 2 /Launcher 3 >> endobj\n"],
            'lower-case is not a PDF marker name'      => [self::HDR . "1 0 obj << /js 1 /javascript 2 >> endobj\n"],
            // Over 1 MB: the old regex failed here and fell back to scanning image bytes.
            'large (3 MB) scanned page with /JS bytes' => [self::HDR . self::stream(
                '/Type /XObject /Subtype /Image /Width 1224 /Height 1742 /Filter /DCTDecode',
                "\xFF\xD8" . str_repeat("\x10 /JS /XFA /Launch\xFF", 170000) . "\xFF\xD9"
            )],
        ];
    }

    /**
     * @dataProvider genuinePdfs
     */
    public function test_genuine_scanned_pdf_is_accepted(string $bytes): void
    {
        $this->assertTrue($this->passes($bytes));
    }
}
