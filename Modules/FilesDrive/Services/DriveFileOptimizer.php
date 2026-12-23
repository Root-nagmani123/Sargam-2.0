<?php

namespace Modules\FilesDrive\Services;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException as ProcessRuntimeException;

class DriveFileOptimizer
{
    /** What was done to the file, when the general message would not be accurate. */
    private ?string $note = null;

    /** When the time allowed for one file runs out; null means no limit. */
    private ?float $deadline = null;

    public function supports(?string $mimeType): bool
    {
        return $mimeType === 'application/pdf'
            || (is_string($mimeType) && str_starts_with($mimeType, 'image/') && $mimeType !== 'image/svg+xml');
    }

    public function optimize(string $sourcePath, string $mimeType, string $outputDirectory): array
    {
        $this->note = null;
        $timeout = (float) config('filesdrive.optimizer.timeout', 50);
        $this->deadline = $timeout > 0 ? microtime(true) + $timeout : null;

        $sourceSize = filesize($sourcePath);
        if ($sourceSize === false) {
            return $this->result(null, 0, 'failed', 'Unable to inspect the uploaded file for optimization.');
        }

        $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        $candidatePath = $outputDirectory . DIRECTORY_SEPARATOR . 'optimized-' . bin2hex(random_bytes(8)) . '.' . $extension;

        try {
            if ($mimeType === 'application/pdf') {
                $candidatePath = $this->optimizePdf($sourcePath, $candidatePath);
            } elseif ($mimeType === 'image/jpeg') {
                $candidatePath = $this->optimizeJpeg($sourcePath, $candidatePath);
            } elseif ($mimeType === 'image/png') {
                $candidatePath = $this->optimizePng($sourcePath, $candidatePath);
            } elseif ($mimeType !== 'image/svg+xml' && str_starts_with($mimeType, 'image/')) {
                $candidatePath = $this->optimizeWithImageMagick($sourcePath, $candidatePath, $mimeType);
            } else {
                return $this->result(null, $sourceSize, 'unsupported', 'No format-specific lossless optimizer is configured; the original file was preserved.');
            }
        } catch (OptimizerUnavailable $exception) {
            $this->cleanupCandidate($candidatePath);

            return $this->result(null, $sourceSize, 'unavailable', $exception->getMessage());
        } catch (OptimizerFailure $exception) {
            $this->cleanupCandidate($candidatePath);

            return $this->result(null, $sourceSize, 'failed', $exception->getMessage());
        }

        if ($candidatePath === null && $mimeType === 'application/pdf') {
            return $this->result(null, $sourceSize, 'unchanged', 'Optimization could not reduce this file; the original was preserved.');
        }

        if ($candidatePath === null || ! is_file($candidatePath)) {
            return $this->result(null, $sourceSize, 'failed', 'The optimizer did not create a valid output file; the original file was preserved.');
        }

        $candidateMime = (new \finfo(FILEINFO_MIME_TYPE))->file($candidatePath) ?: null;
        if (! $this->mimeTypesMatch($mimeType, $candidateMime)) {
            $this->cleanupCandidate($candidatePath);

            return $this->result(null, $sourceSize, 'failed', 'The optimizer output format did not match the upload; the original file was preserved.');
        }

        $candidateSize = filesize($candidatePath);
        if ($candidateSize === false || $candidateSize < 1) {
            $this->cleanupCandidate($candidatePath);

            return $this->result(null, $sourceSize, 'failed', 'The optimizer output was empty; the original file was preserved.');
        }

        if ($candidateSize >= $sourceSize) {
            $this->cleanupCandidate($candidatePath);

            return $this->result(null, $sourceSize, 'unchanged', 'Optimization could not reduce this file; the original was preserved.');
        }

        $message = $this->note ?? (str_starts_with($mimeType, 'image/')
            ? 'Image optimized with the configured quality setting.'
            : 'PDF optimized with the configured compression preset.');

        return $this->result($candidatePath, $candidateSize, 'optimized', $message);
    }

    private function optimizePdf(string $sourcePath, string $candidatePath): ?string
    {
        if ($this->pdfHasSignatureByteRange($sourcePath)) {
            throw new OptimizerFailure('The PDF is digitally signed and was preserved without optimization.');
        }

        $pageCount = $this->run([
            config('filesdrive.optimizer.qpdf'),
            '--warning-exit-0',
            '--show-npages',
            $sourcePath,
        ]);
        if (! $pageCount['success']) {
            throw new OptimizerFailure('The PDF could not be safely inspected; the original PDF was preserved.');
        }

        $ghostscript = (string) config('filesdrive.optimizer.ghostscript', 'gs');
        try {
            $optimized = $this->run([
                $ghostscript,
                '-sDEVICE=pdfwrite',
                '-dCompatibilityLevel=1.4',
                '-dSAFER',
                '-dPDFSETTINGS='.config('filesdrive.optimizer.pdf_preset', '/ebook'),
                '-dNOPAUSE',
                '-dQUIET',
                '-dBATCH',
                '-sOutputFile='.$candidatePath,
                $sourcePath,
            ]);
        } catch (OptimizerUnavailable) {
            $this->note = 'PDF compressed losslessly; images inside it were not reduced because Ghostscript is not installed.';
            $optimized = $this->run([
                config('filesdrive.optimizer.qpdf'),
                '--warning-exit-0',
                $sourcePath,
                '--recompress-flate',
                '--compression-level=9',
                $candidatePath,
            ]);
        }
        if (! $optimized['success']) {
            throw new OptimizerFailure('The PDF optimizer could not process this file; the original PDF was preserved.');
        }

        $sourceSize = filesize($sourcePath);
        $optimizedSize = is_file($candidatePath) ? filesize($candidatePath) : false;
        if ($sourceSize === false || $optimizedSize === false || $optimizedSize < 1) {
            throw new OptimizerFailure('The PDF optimizer did not create a valid output; the original PDF was preserved.');
        }
        if ($optimizedSize >= $sourceSize) {
            $this->cleanupCandidate($candidatePath);

            return null;
        }

        $validation = $this->run([
            config('filesdrive.optimizer.qpdf'),
            '--warning-exit-0',
            '--check',
            $candidatePath,
        ]);
        $optimizedPageCount = $this->run([
            config('filesdrive.optimizer.qpdf'),
            '--warning-exit-0',
            '--show-npages',
            $candidatePath,
        ]);
        $sourcePages = $this->extractPageCount($pageCount['output']);
        $optimizedPages = $this->extractPageCount($optimizedPageCount['output']);
        if (! $validation['success']
            || ! $optimizedPageCount['success']
            || $sourcePages === null
            || $optimizedPages === null
            || $optimizedPages !== $sourcePages) {
            $this->cleanupCandidate($candidatePath);
            throw new OptimizerFailure('The optimized PDF did not pass validation; the original PDF was preserved.');
        }

        return $candidatePath;
    }

    private function extractPageCount(string $output): ?string
    {
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && ctype_digit($line)) {
                return $line;
            }
        }

        return null;
    }

    private function pdfHasSignatureByteRange(string $path): bool
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new OptimizerFailure('PDF signature status could not be verified; the original PDF was preserved.');
        }

        $overlap = '';
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 1048576);
                if ($chunk === false) {
                    throw new OptimizerFailure('PDF signature status could not be verified; the original PDF was preserved.');
                }

                $buffer = $overlap . $chunk;
                if (preg_match_all('/\/((?:[a-z0-9]|#[0-9a-f]{2}){1,32})/i', $buffer, $matches)) {
                    foreach ($matches[1] as $name) {
                        $decoded = preg_replace_callback(
                            '/#([0-9a-f]{2})/i',
                            fn (array $match) => chr(hexdec($match[1])),
                            $name
                        );
                        if ($decoded === 'ByteRange') {
                            return true;
                        }
                    }
                }

                $overlap = substr($buffer, -128);
            }
        } finally {
            fclose($stream);
        }

        return false;
    }

    private function optimizeJpeg(string $sourcePath, string $candidatePath): ?string
    {
        $resultPath = $candidatePath;
        $result = $this->run([
            config('filesdrive.optimizer.imagemagick'),
            $sourcePath,
            '-auto-orient',
            '-resize',
            $this->imageMaxDimension().'x'.$this->imageMaxDimension().'>',
            '-strip',
            '-sampling-factor',
            '4:2:0',
            '-quality',
            (string) $this->imageQuality(),
            $resultPath,
        ]);
        if (! $result['success']) {
            Log::warning('JPEG optimization process failed.', [
                'output' => $result['output'],
            ]);
            $this->cleanupCandidate($resultPath);
            throw new OptimizerFailure('The JPEG optimizer could not process this file; the original image was preserved.');
        }

        if (! is_file($resultPath)) {
            $this->cleanupCandidate($resultPath);
            throw new OptimizerFailure('The JPEG optimizer did not create an output file; the original image was preserved.');
        }

        return $resultPath;
    }

    private function optimizePng(string $sourcePath, string $candidatePath): ?string
    {
        if ($this->pngIsAnimated($sourcePath)) {
            throw new OptimizerFailure('Animated PNG files are not optimized; the original image was preserved.');
        }

        $qualityMin = max(40, min(100, (int) config('filesdrive.optimizer.png_quality_min', 70)));
        $qualityMax = max($qualityMin, min(100, (int) config('filesdrive.optimizer.png_quality_max', 85)));

        try {
            $quantized = $this->run([
                config('filesdrive.optimizer.pngquant'),
                '--quality='.$qualityMin.'-'.$qualityMax,
                '--speed',
                '3',
                '--force',
                '--output',
                $candidatePath,
                $sourcePath,
            ]);
        } catch (OptimizerUnavailable) {
            $quantized = ['success' => false];
        }

        $sourceSize = filesize($sourcePath);
        $candidateSize = is_file($candidatePath) ? filesize($candidatePath) : false;
        if ($quantized['success'] && $sourceSize !== false && $candidateSize !== false
            && $candidateSize > 0 && $candidateSize < $sourceSize) {
            return $candidatePath;
        }

        // pngquant is missing, or cannot keep the minimum quality: only a lossless pass is safe
        $this->cleanupCandidate($candidatePath);
        $this->note = 'PNG compressed losslessly; no image detail was changed.';

        return $this->optimizePngLosslessly($sourcePath, $candidatePath);
    }

    /** An animated PNG has an acTL chunk before its image data. */
    private function pngIsAnimated(string $path): bool
    {
        $header = (string) file_get_contents($path, false, null, 0, 1048576);
        $imageData = strpos($header, 'IDAT');

        return str_contains($imageData === false ? $header : substr($header, 0, $imageData), 'acTL');
    }

    /** The extended WebP header (VP8X) has a flag for animation. */
    private function webpIsAnimated(string $path): bool
    {
        $header = (string) file_get_contents($path, false, null, 0, 21);

        return strlen($header) === 21 && substr($header, 12, 4) === 'VP8X' && (ord($header[20]) & 0x02) !== 0;
    }

    private function optimizePngLosslessly(string $sourcePath, string $candidatePath): ?string
    {
        $result = $this->run([
            config('filesdrive.optimizer.optipng'),
            '-o2',
            '-out',
            $candidatePath,
            $sourcePath,
        ]);
        if (! $result['success']) {
            throw new OptimizerFailure('The PNG optimizer could not process this file; the original image was preserved.');
        }

        return $candidatePath;
    }

    private function optimizeWithImageMagick(string $sourcePath, string $candidatePath, string $mimeType): ?string
    {
        // Frames can be smaller than the canvas, so resizing would misplace them
        if ($mimeType === 'image/webp' && $this->webpIsAnimated($sourcePath)) {
            throw new OptimizerFailure('Animated WebP files are not optimized; the original image was preserved.');
        }

        $command = [config('filesdrive.optimizer.imagemagick'), $sourcePath];
        if (in_array($mimeType, ['image/webp', 'image/tiff'], true)) {
            $command = array_merge($command, ['-resize', $this->imageMaxDimension().'x'.$this->imageMaxDimension().'>']);
        }
        if (in_array($mimeType, ['image/webp', 'image/tiff'], true)) {
            $command = array_merge($command, ['-strip']);
        }
        if ($mimeType === 'image/gif') {
            $command = array_merge($command, ['-layers', 'Optimize']);
        } elseif ($mimeType === 'image/webp') {
            $command = array_merge($command, [
                '-define',
                'webp:method=6',
                '-quality',
                (string) $this->imageQuality(),
            ]);
        } elseif ($mimeType === 'image/tiff') {
            $command = array_merge($command, ['-compress', 'JPEG', '-quality', (string) $this->imageQuality()]);
        } else {
            $command = array_merge($command, ['-compress', 'RLE']);
        }
        $command[] = $candidatePath;

        $result = $this->run($command);
        if (! $result['success']) {
            throw new OptimizerFailure('The image optimizer could not process this file; the original image was preserved.');
        }

        if (! in_array($mimeType, ['image/gif', 'image/tiff', 'image/webp'], true)
            && ! $this->sameImagePixels($sourcePath, $candidatePath)) {
            $this->cleanupCandidate($candidatePath);
            throw new OptimizerFailure('The optimized image did not pass a pixel-preservation check; the original image was preserved.');
        }

        return $candidatePath;
    }

    private function imageQuality(): int
    {
        return max(40, min(95, (int) config('filesdrive.optimizer.image_quality', 65)));
    }

    private function imageMaxDimension(): int
    {
        return max(512, min(12000, (int) config('filesdrive.optimizer.image_max_dimension', 2560)));
    }

    private function sameImagePixels(string $sourcePath, string $candidatePath): bool
    {
        $metadata = $this->run([
            config('filesdrive.optimizer.imagemagick'),
            'identify',
            '-format',
            "%w|%h|%T|%D\n",
            $sourcePath,
        ]);
        $candidateMetadata = $this->run([
            config('filesdrive.optimizer.imagemagick'),
            'identify',
            '-format',
            "%w|%h|%T|%D\n",
            $candidatePath,
        ]);
        if (! $metadata['success'] || ! $candidateMetadata['success']) {
            return false;
        }

        $sourceFrames = array_values(array_filter(explode("\n", trim($metadata['output']))));
        $candidateFrames = array_values(array_filter(explode("\n", trim($candidateMetadata['output']))));
        if ($sourceFrames === [] || $sourceFrames !== $candidateFrames) {
            return false;
        }

        foreach (array_keys($sourceFrames) as $frame) {
            $sourceFrame = $sourcePath . '[' . $frame . ']';
            $candidateFrame = $candidatePath . '[' . $frame . ']';
            $comparison = $this->run([
                config('filesdrive.optimizer.imagemagick'),
                'compare',
                '-metric',
                'AE',
                $sourceFrame,
                $candidateFrame,
                'null:',
            ]);
            if (! $comparison['success']) {
                return false;
            }
        }

        return true;
    }

    private function run(array $command): array
    {
        $binary = (string) $command[0];
        $binaryExists = str_contains($binary, DIRECTORY_SEPARATOR) || str_contains($binary, '/')
            ? is_file($binary)
            : (new ExecutableFinder())->find($binary) !== null;
        if (! $binaryExists) {
            throw new OptimizerUnavailable('A required local optimizer is not installed; the original file was preserved.');
        }

        $remaining = $this->deadline === null ? null : $this->deadline - microtime(true);
        if ($remaining !== null && $remaining <= 0) {
            throw new OptimizerFailure('Optimization took too long; the original file was preserved.');
        }

        try {
            $process = new Process($command);
            $process->setTimeout($remaining);
            $process->run();
        } catch (ProcessTimedOutException $exception) {
            throw new OptimizerFailure('Optimization took too long; the original file was preserved.');
        } catch (ProcessRuntimeException $exception) {
            throw new OptimizerFailure('The local optimizer could not start; the original file was preserved.');
        }

        return [
            'success' => $process->isSuccessful(),
            'output' => $process->getOutput() . $process->getErrorOutput(),
        ];
    }

    private function result(?string $path, int $size, string $status, string $message): array
    {
        return [
            'path' => $path,
            'size' => $size,
            'status' => $status,
            'message' => $message,
        ];
    }

    private function mimeTypesMatch(string $expected, ?string $actual): bool
    {
        $aliases = [
            'image/bmp' => ['image/x-ms-bmp'],
            'image/tiff' => ['image/x-tiff'],
        ];

        return $actual === $expected || in_array($actual, $aliases[$expected] ?? [], true);
    }

    public function cleanupCandidate(string $path): void
    {
        // Suppressed: a leftover temporary file must not fail the upload, and is pruned later
        if (is_file($path) && ! @unlink($path)) {
            Log::warning('A temporary drive optimizer output could not be removed.', [
                'path' => $path,
            ]);
        }

        $directory = dirname($path);
        if (str_starts_with(basename($directory), 'jpeg-') && is_dir($directory)) {
            foreach (new \FilesystemIterator($directory) as $entry) {
                if ($entry->isFile() && ! unlink($entry->getPathname())) {
                    Log::warning('A temporary drive optimizer directory could not be removed.', [
                        'path' => $entry->getPathname(),
                    ]);
                }
            }

            try {
                if (! rmdir($directory)) {
                    Log::warning('A temporary drive optimizer directory could not be removed.', [
                        'path' => $directory,
                    ]);
                }
            } catch (\ErrorException $exception) {
                Log::warning('A temporary drive optimizer directory could not be removed.', [
                    'path' => $directory,
                ]);
            }
        }
    }
}

class OptimizerUnavailable extends \RuntimeException
{
}

class OptimizerFailure extends \RuntimeException
{
}
