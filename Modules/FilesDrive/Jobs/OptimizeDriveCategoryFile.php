<?php

namespace Modules\FilesDrive\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\FilesDrive\Entities\DriveCategoryFile;
use Modules\FilesDrive\Services\DriveFileOptimizer;
use RuntimeException;
use Throwable;

class OptimizeDriveCategoryFile implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 0;

    public function __construct(public int $fileId) {}

    public function handle(DriveFileOptimizer $optimizer): void
    {
        set_time_limit(0);

        $file = DriveCategoryFile::query()->find($this->fileId);
        if (! $file || ! $optimizer->supports($file->mime_type)) {
            return;
        }

        $disk = Storage::disk('private');
        $originalPath = $file->storage_path;
        if (! $disk->exists($originalPath)) {
            Log::warning('A queued drive file could not be optimized because its stored file is missing.', [
                'file_id' => $file->getKey(),
                'path' => $originalPath,
            ]);

            return;
        }

        $temporarySourcePath = null;
        $candidatePath = null;
        $targetPath = null;
        $targetStored = false;
        try {
            if ($file->storage_compressed) {
                $temporarySourcePath = $this->decompressToTemporaryFile($disk, $file);
                $sourcePath = $disk->path($temporarySourcePath);
            } else {
                $sourcePath = $disk->path($originalPath);
            }

            $optimization = $optimizer->optimize(
                $sourcePath,
                (string) $file->mime_type,
                $disk->path('drive_upload_assembly')
            );
            $candidatePath = $optimization['path'];
            if ($optimization['status'] !== 'optimized' || ! is_string($candidatePath) || ! is_file($candidatePath)) {
                if ($optimization['status'] !== 'unchanged') {
                    Log::warning('A queued drive file was kept in its original form.', [
                        'file_id' => $file->getKey(),
                        'status' => $optimization['status'],
                        'message' => $optimization['message'],
                    ]);
                }

                return;
            }

            $extension = pathinfo($file->file_name, PATHINFO_EXTENSION);
            $targetName = 'optimized-' . $file->getKey() . '-' . Str::uuid()
                . ($extension !== '' ? '.' . $extension : '');
            $targetPath = dirname($originalPath) . '/' . $targetName;
            $stream = fopen($candidatePath, 'rb');
            if ($stream === false) {
                throw new RuntimeException('Unable to read the optimized drive file.');
            }
            try {
                $targetStored = $disk->put($targetPath, $stream);
            } finally {
                fclose($stream);
            }
            if (! $targetStored) {
                throw new RuntimeException('Unable to store the optimized drive file.');
            }

            DB::transaction(function () use ($file, $originalPath, $targetPath, $optimization) {
                $lockedFile = DriveCategoryFile::query()
                    ->whereKey($file->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($lockedFile->storage_path !== $originalPath) {
                    throw new RuntimeException('The drive file changed while optimization was running.');
                }

                $lockedFile->forceFill([
                    'storage_path' => $targetPath,
                    'file_size' => $optimization['size'],
                    'storage_compressed' => false,
                ])->save();
            });
        } catch (Throwable $exception) {
            if ($targetStored && $targetPath !== null) {
                $disk->delete($targetPath);
            }
            Log::warning('Background drive file optimization did not complete; the original file was preserved.', [
                'file_id' => $file->getKey(),
                'error' => $exception->getMessage(),
            ]);

            return;
        } finally {
            if ($temporarySourcePath !== null) {
                $disk->delete($temporarySourcePath);
            }
            if (is_string($candidatePath) && is_file($candidatePath)) {
                $optimizer->cleanupCandidate($candidatePath);
            }
        }

        if (! $disk->delete($originalPath)) {
            Log::warning('The original drive file could not be removed after background optimization.', [
                'file_id' => $file->getKey(),
                'path' => $originalPath,
            ]);
        }
    }

    private function decompressToTemporaryFile($disk, DriveCategoryFile $file): string
    {
        $disk->makeDirectory('drive_upload_assembly');
        $relativePath = 'drive_upload_assembly/queued-' . Str::uuid()
            . '.' . pathinfo($file->file_name, PATHINFO_EXTENSION);
        $source = gzopen($disk->path($file->storage_path), 'rb');
        $destination = fopen($disk->path($relativePath), 'wb');
        if ($source === false || $destination === false) {
            if (is_resource($source)) gzclose($source);
            if (is_resource($destination)) fclose($destination);
            throw new RuntimeException('Unable to open the compressed drive file.');
        }

        try {
            while (! gzeof($source)) {
                $chunk = gzread($source, 1048576);
                if ($chunk === false || ($chunk !== '' && fwrite($destination, $chunk) !== strlen($chunk))) {
                    throw new RuntimeException('Unable to fully decompress the drive file.');
                }
            }
        } catch (Throwable $exception) {
            $disk->delete($relativePath);
            throw $exception;
        } finally {
            gzclose($source);
            fclose($destination);
        }

        if (filesize($disk->path($relativePath)) !== $file->file_size) {
            $disk->delete($relativePath);
            throw new RuntimeException('The decompressed drive file size does not match its metadata.');
        }

        return $relativePath;
    }
}
