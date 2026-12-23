<?php

namespace Modules\FilesDrive\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\FilesDrive\Entities\DriveCategory;
use Modules\FilesDrive\Entities\DriveCategoryFile;
use Modules\FilesDrive\Entities\DriveCategoryFileLog;
use Modules\FilesDrive\Entities\DriveUploadSession;
use RuntimeException;
use Throwable;

class DriveFileUploadService
{
    public const MAX_FILE_SIZE_BYTES = 4294967296;
    public const PREFERRED_CHUNK_SIZE_BYTES = 8388608;
    public const UPLOAD_EXPIRY_HOURS = 24;

    /** An upload with no new chunk for this long no longer reserves disk space. */
    private const RESERVATION_HOURS = 1;

    private const TEMP_SPACE_MARGIN_BYTES = 67108864;

    public function chunkSizeBytes(): int
    {
        $maxRequestBytes = min(
            $this->iniSizeInBytes(ini_get('upload_max_filesize')),
            $this->iniSizeInBytes(ini_get('post_max_size'))
        );
        $safeRequestBytes = $maxRequestBytes - 262144;

        if ($safeRequestBytes < 65536) {
            throw ValidationException::withMessages([
                'file' => 'The server upload limit is too low for chunked uploads. Increase upload_max_filesize and post_max_size.',
            ]);
        }

        return min(self::PREFERRED_CHUNK_SIZE_BYTES, $safeRequestBytes);
    }

    /** @return int how many expired uploads were removed */
    public function pruneExpiredUploads(): int
    {
        $disk = Storage::disk('private');
        $expired = DriveUploadSession::query()
            ->where('expires_at', '<=', now())
            ->limit(20)
            ->get();

        foreach ($expired as $upload) {
            $disk->deleteDirectory($this->chunkDirectory($upload->getKey()));
            $upload->delete();
        }

        return $expired->count();
    }

    /**
     * Removes assembly files left by a finalization that was cut off.
     *
     * @return int how many files were removed
     */
    public function pruneStaleAssemblyFiles(): int
    {
        $disk = Storage::disk('private');
        $cutoff = now()->subHours(self::UPLOAD_EXPIRY_HOURS)->getTimestamp();
        $stale = array_filter(
            $disk->files('drive_upload_assembly'),
            fn (string $path) => $disk->lastModified($path) < $cutoff
        );
        $disk->delete($stale);

        return count($stale);
    }

    public function start(
        DriveCategory $category,
        int|string $userId,
        array $data
    ): DriveUploadSession {
        abort_unless($category->status === DriveCategory::STATUS_ACTIVE, 403, 'Files can only be uploaded to active categories.');

        $this->pruneExpiredUploads();

        $fileSize = (int) $data['file_size'];
        $originalFileSize = (int) $data['original_size'];
        $isCompressed = filter_var($data['is_compressed'], FILTER_VALIDATE_BOOLEAN);
        if (($isCompressed && $fileSize >= $originalFileSize)
            || (! $isCompressed && $fileSize !== $originalFileSize)) {
            throw ValidationException::withMessages([
                'file_size' => 'The compressed and original file sizes do not match the upload mode.',
            ]);
        }

        // Each chunk moves expires_at forward, so this counts only uploads active in the last hour
        $reservedBytes = (int) DriveUploadSession::query()
            ->where('expires_at', '>', now()->addHours(self::UPLOAD_EXPIRY_HOURS - self::RESERVATION_HOURS))
            ->sum('original_file_size');
        $this->ensureFreeSpace(
            (4 * $reservedBytes) + (4 * max($fileSize, $originalFileSize))
                + self::TEMP_SPACE_MARGIN_BYTES
        );

        $originalName = $this->safeOriginalName($data['original_name']);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $extension = substr((string) preg_replace('/[^a-zA-Z0-9]/', '', $extension), 0, 20);
        $desiredName = $this->safeDesiredName($data['desired_name'], $extension);
        $chunkSize = $this->chunkSizeBytes();

        return DriveUploadSession::create([
            'id' => (string) Str::uuid(),
            'drive_category_id' => $category->getKey(),
            'user_id' => $userId,
            'original_name' => $originalName,
            'desired_name' => $desiredName,
            'extension' => $extension ?: null,
            'mime_type' => $data['mime_type'] ?? null,
            'file_size' => $fileSize,
            'original_file_size' => $originalFileSize,
            'is_compressed' => $isCompressed,
            'chunk_size' => $chunkSize,
            'total_chunks' => (int) ceil($fileSize / $chunkSize),
            'expires_at' => now()->addHours(self::UPLOAD_EXPIRY_HOURS),
        ]);
    }

    public function storeChunk(
        DriveCategory $category,
        DriveUploadSession $upload,
        int|string $userId,
        int $chunkIndex,
        UploadedFile $chunk
    ): void {
        $this->assertOwnedUpload($category, $upload, $userId);

        if ($chunkIndex < 0 || $chunkIndex >= $upload->total_chunks) {
            throw ValidationException::withMessages(['chunk_index' => 'The chunk index is invalid.']);
        }

        $expectedSize = min(
            $upload->chunk_size,
            $upload->file_size - ($chunkIndex * $upload->chunk_size)
        );
        if ($chunk->getSize() !== $expectedSize) {
            throw ValidationException::withMessages(['chunk' => 'The uploaded chunk size is invalid. Please retry this chunk.']);
        }

        $disk = Storage::disk('private');
        $directory = $this->chunkDirectory($upload->getKey());
        $disk->makeDirectory($directory);

        $targetPath = $directory . '/' . str_pad((string) $chunkIndex, 6, '0', STR_PAD_LEFT) . '.part';
        $temporaryPath = $targetPath . '.' . Str::uuid() . '.tmp';
        $stream = fopen($chunk->getRealPath(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to read the uploaded chunk.');
        }

        try {
            $stored = $disk->put($temporaryPath, $stream);
        } finally {
            fclose($stream);
        }

        if (! $stored) {
            throw new RuntimeException('Unable to store the uploaded chunk.');
        }

        $disk->delete($targetPath);
        if (! $disk->move($temporaryPath, $targetPath)) {
            $disk->delete($temporaryPath);
            throw new RuntimeException('Unable to finalize the uploaded chunk.');
        }

        $upload->forceFill([
            'expires_at' => now()->addHours(self::UPLOAD_EXPIRY_HOURS),
        ])->save();
    }

    public function complete(
        DriveCategory $category,
        DriveUploadSession $upload,
        int|string $userId,
        int|string $employeeId,
        DriveFileOptimizer $optimizer
    ): array {
        $this->assertOwnedUpload($category, $upload, $userId);

        $disk = Storage::disk('private');
        $chunkDirectory = $this->chunkDirectory($upload->getKey());
        $missingChunks = [];

        for ($index = 0; $index < $upload->total_chunks; $index++) {
            if (! $disk->exists($chunkDirectory . '/' . str_pad((string) $index, 6, '0', STR_PAD_LEFT) . '.part')) {
                $missingChunks[] = $index;
            }
        }

        if ($missingChunks !== []) {
            throw ValidationException::withMessages([
                'upload' => 'Some upload chunks are missing. Retry the upload before completing it.',
            ]);
        }

        $originalFileSize = max($upload->file_size, $upload->original_file_size);
        $this->ensureFreeSpace((3 * $originalFileSize) + self::TEMP_SPACE_MARGIN_BYTES);
        $assembledExtension = $upload->extension ? '.' . $upload->extension : '.tmp';
        $assembledPath = 'drive_upload_assembly/' . Str::uuid() . $assembledExtension;
        $disk->makeDirectory('drive_upload_assembly');
        $this->assembleChunks($disk, $upload, $chunkDirectory, $assembledPath);

        $temporarySourcePath = null;
        $optimization = [
            'path' => null,
            'size' => $upload->is_compressed ? $upload->original_file_size : $upload->file_size,
            'status' => 'not_applicable',
            'message' => null,
        ];
        try {
            if ($upload->is_compressed) {
                [$mimeType] = $this->inspectCompressedUpload($disk, $assembledPath, $upload);
            } else {
                $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($disk->path($assembledPath))
                    ?: $upload->mime_type;
            }

            if ($optimizer->supports($mimeType)) {
                if ($upload->is_compressed) {
                    $temporarySourcePath = $this->decompressForOptimization($disk, $assembledPath, $upload);
                    $sourcePath = $disk->path($temporarySourcePath);
                } else {
                    $sourcePath = $disk->path($assembledPath);
                }

                $optimization = $optimizer->optimize(
                    $sourcePath,
                    $mimeType,
                    $disk->path('drive_upload_assembly')
                );
                if ($optimization['status'] !== 'optimized') {
                    Log::warning('A drive file was stored without format-specific optimization.', [
                        'upload_id' => $upload->getKey(),
                        'mime_type' => $mimeType,
                        'status' => $optimization['status'],
                        'message' => $optimization['message'],
                    ]);
                }
            } elseif (str_starts_with((string) $mimeType, 'image/')) {
                $optimization['status'] = 'unsupported';
                $optimization['message'] = 'No format-specific optimizer is configured; the original image was preserved.';
            }
        } catch (Throwable $exception) {
            $disk->delete(array_filter([$assembledPath, $temporarySourcePath]));
            throw $exception;
        }

        if ($temporarySourcePath !== null) {
            $disk->delete($temporarySourcePath);
            $temporarySourcePath = null;
        }

        $optimized = $optimization['status'] === 'optimized';
        $effectivePath = $optimized
            ? $this->privateRelativePath($disk, $optimization['path'])
            : $assembledPath;
        $storedSize = $optimized
            ? $optimization['size']
            : ($upload->is_compressed ? $upload->original_file_size : $upload->file_size);
        $storageCompressed = ! $optimized && $upload->is_compressed;
        $finalPath = null;

        try {
            $file = DB::transaction(function () use (
                $category,
                $upload,
                $userId,
                $employeeId,
                $disk,
                $effectivePath,
                $mimeType,
                $storedSize,
                $storageCompressed,
                &$finalPath
            ) {
                $lockedUpload = DriveUploadSession::query()
                    ->whereKey($upload->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->assertOwnedUpload($category, $lockedUpload, $userId);

                $lockedCategory = DriveCategory::query()
                    ->whereKey($category->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                abort_unless($lockedCategory->status === DriveCategory::STATUS_ACTIVE, 403, 'Files can only be uploaded to active categories.');

                $storageDirectory = 'drive_files/' . $lockedCategory->getKey() . '/' . Str::uuid();
                $storageSuffix = $storageCompressed ? '.gz' : '';
                $maxFileNameLength = 240
                    - mb_strlen($disk->path($storageDirectory))
                    - 1
                    - mb_strlen($storageSuffix);
                $extensionLength = $lockedUpload->extension ? mb_strlen($lockedUpload->extension) + 1 : 0;
                if ($maxFileNameLength <= $extensionLength) {
                    throw ValidationException::withMessages([
                        'desired_name' => 'The storage path is too long for this file name.',
                    ]);
                }

                $fileName = $this->uniqueFileName($lockedUpload, min(255, $maxFileNameLength));
                $finalPath = $storageDirectory . '/' . $fileName . $storageSuffix;
                $disk->makeDirectory(dirname($finalPath));
                if (! $disk->move($effectivePath, $finalPath)) {
                    throw new RuntimeException('Unable to move the completed file into storage.');
                }

                $file = DriveCategoryFile::create([
                    'drive_category_id' => $lockedCategory->getKey(),
                    'file_name' => $fileName,
                    'original_name' => $lockedUpload->original_name,
                    'storage_path' => $finalPath,
                    'mime_type' => $mimeType,
                    'file_size' => $storedSize,
                    'storage_compressed' => $storageCompressed,
                    'uploaded_by' => $employeeId,
                ]);
                DriveCategoryFileLog::create([
                    'drive_category_id' => $lockedCategory->getKey(),
                    'drive_category_name' => $lockedCategory->drive_name,
                    'drive_category_file_id' => $file->getKey(),
                    'file_name' => $file->file_name,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'file_size' => $file->file_size,
                    'action' => DriveCategoryFileLog::ACTION_UPLOADED,
                    'employee_id' => $employeeId,
                ]);
                $lockedUpload->delete();

                return $file;
            });
        } catch (Throwable $exception) {
            $disk->delete(array_filter([$assembledPath, $temporarySourcePath, $effectivePath]));
            if ($finalPath !== null) {
                $disk->delete($finalPath);
            }
            if ($optimized) {
                $optimizer->cleanupCandidate($optimization['path']);
            }

            throw $exception;
        }

        if ($effectivePath !== $assembledPath) {
            $disk->delete($assembledPath);
        }
        if ($optimized) {
            $optimizer->cleanupCandidate($optimization['path']);
        }

        try {
            $chunksDeleted = $disk->deleteDirectory($chunkDirectory);
        } catch (Throwable $exception) {
            $chunksDeleted = false;
        }

        if (! $chunksDeleted) {
            Log::warning('A completed drive upload left temporary chunks behind.', [
                'upload_id' => $upload->getKey(),
                'category_id' => $category->getKey(),
            ]);
        }

        return [
            'file' => $file,
            'optimized' => $optimized,
            'optimization_message' => $optimization['message'],
        ];
    }

    public function cancel(
        DriveCategory $category,
        DriveUploadSession $upload,
        int|string $userId
    ): void {
        if ((string) $upload->drive_category_id !== (string) $category->getKey()
            || (string) $upload->user_id !== (string) $userId) {
            abort(404);
        }

        Storage::disk('private')->deleteDirectory($this->chunkDirectory($upload->getKey()));
        $upload->delete();
    }

    private function assertOwnedUpload(DriveCategory $category, DriveUploadSession $upload, int|string $userId): void
    {
        if ((string) $upload->drive_category_id !== (string) $category->getKey()
            || (string) $upload->user_id !== (string) $userId) {
            abort(404);
        }

        if ($upload->expires_at->isPast()) {
            $this->cancel($category, $upload, $userId);
            abort(410, 'This upload session has expired. Start the upload again.');
        }

        abort_unless($category->status === DriveCategory::STATUS_ACTIVE, 403, 'Files can only be uploaded to active categories.');
    }

    private function assembleChunks($disk, DriveUploadSession $upload, string $chunkDirectory, string $assembledPath): void
    {
        $output = fopen($disk->path($assembledPath), 'wb');
        if ($output === false) {
            throw new RuntimeException('Unable to create the assembled file.');
        }

        $bytesWritten = 0;
        try {
            for ($index = 0; $index < $upload->total_chunks; $index++) {
                $chunkPath = $chunkDirectory . '/' . str_pad((string) $index, 6, '0', STR_PAD_LEFT) . '.part';
                $input = $disk->readStream($chunkPath);
                if (! is_resource($input)) {
                    throw new RuntimeException('Unable to read an uploaded chunk.');
                }

                try {
                    $copied = stream_copy_to_stream($input, $output);
                } finally {
                    fclose($input);
                }

                if ($copied === false) {
                    throw new RuntimeException('Unable to assemble the uploaded file.');
                }
                $bytesWritten += $copied;
            }

            if (! fflush($output)) {
                throw new RuntimeException('Unable to flush the assembled file to storage.');
            }
        } catch (Throwable $exception) {
            fclose($output);
            $disk->delete($assembledPath);
            throw $exception;
        }

        fclose($output);
        if ($bytesWritten !== $upload->file_size) {
            $disk->delete($assembledPath);
            throw new RuntimeException('The assembled file size does not match the uploaded file.');
        }
    }

    private function inspectCompressedUpload($disk, string $assembledPath, DriveUploadSession $upload): array
    {
        $stream = gzopen($disk->path($assembledPath), 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the compressed upload.');
        }

        $bytesRead = 0;
        $sample = '';
        try {
            while (! gzeof($stream)) {
                $chunk = gzread($stream, 1048576);
                if ($chunk === false) {
                    throw new RuntimeException('The compressed upload is invalid or damaged.');
                }

                if ($chunk === '') {
                    continue;
                }

                $bytesRead += strlen($chunk);
                if ($bytesRead > $upload->original_file_size) {
                    throw new RuntimeException('The decompressed file is larger than its declared original size.');
                }

                if (strlen($sample) < 262144) {
                    $sample .= substr($chunk, 0, 262144 - strlen($sample));
                }
            }
        } finally {
            gzclose($stream);
        }

        if ($bytesRead !== $upload->original_file_size) {
            throw new RuntimeException('The decompressed file size does not match the declared original size.');
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($sample)
            ?: $upload->mime_type;

        return [$mimeType, $bytesRead];
    }

    private function decompressForOptimization($disk, string $assembledPath, DriveUploadSession $upload): string
    {
        $extension = $upload->extension ? '.' . $upload->extension : '.tmp';
        $targetPath = 'drive_upload_assembly/' . Str::uuid() . $extension;
        $input = gzopen($disk->path($assembledPath), 'rb');
        if ($input === false) {
            throw new RuntimeException('Unable to open the compressed upload for optimization.');
        }

        $output = fopen($disk->path($targetPath), 'wb');
        if ($output === false) {
            gzclose($input);
            throw new RuntimeException('Unable to prepare the file for optimization.');
        }

        $bytesWritten = 0;
        try {
            try {
                while (! gzeof($input)) {
                    $chunk = gzread($input, 1048576);
                    if ($chunk === false) {
                        throw new RuntimeException('The compressed upload is invalid or damaged.');
                    }
                    if ($chunk === '') {
                        continue;
                    }
                    if ($bytesWritten + strlen($chunk) > $upload->original_file_size) {
                        throw new RuntimeException('The decompressed file is larger than its declared original size.');
                    }

                    $written = fwrite($output, $chunk);
                    if ($written !== strlen($chunk)) {
                        throw new RuntimeException('Unable to prepare the file for optimization.');
                    }
                    $bytesWritten += $written;
                }

                if (! fflush($output) || $bytesWritten !== $upload->original_file_size) {
                    throw new RuntimeException('The decompressed file size does not match the declared original size.');
                }
            } finally {
                gzclose($input);
                fclose($output);
            }
        } catch (Throwable $exception) {
            $disk->delete($targetPath);
            throw $exception;
        }

        return $targetPath;
    }

    private function privateRelativePath($disk, string $absolutePath): string
    {
        $root = rtrim($disk->path(''), '\\/') . DIRECTORY_SEPARATOR;
        if (! str_starts_with($absolutePath, $root)) {
            throw new RuntimeException('The optimizer output is outside private file storage.');
        }

        return str_replace('\\', '/', substr($absolutePath, strlen($root)));
    }

    private function uniqueFileName(DriveUploadSession $upload, int $maxFileNameLength): string
    {
        $baseName = $upload->desired_name;
        $extension = $upload->extension;

        for ($number = 0; ; $number++) {
            $suffix = $number === 0 ? '' : ' (' . $number . ')';
            $extensionPart = $extension ? '.' . $extension : '';
            $baseLimit = $maxFileNameLength - mb_strlen($suffix . $extensionPart);
            $candidate = mb_substr($baseName, 0, $baseLimit) . $suffix . $extensionPart;

            if (! DriveCategoryFile::query()
                ->where('drive_category_id', $upload->drive_category_id)
                ->where('file_name', $candidate)
                ->exists()) {
                return $candidate;
            }
        }
    }

    private function safeOriginalName(string $originalName): string
    {
        $name = basename(str_replace('\\', '/', $originalName));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);

        return mb_substr($name ?: 'uploaded-file', 0, 255);
    }

    private function safeDesiredName(string $desiredName, string $extension): string
    {
        $name = trim($desiredName);
        if ($extension && str_ends_with(strtolower($name), '.' . $extension)) {
            $name = substr($name, 0, -strlen($extension) - 1);
        }
        $name = preg_replace('/[\/\\\\:*?"<>|\x00-\x1F\x7F]/u', '_', $name);
        $name = trim($name, " .\t\n\r\0\x0B");

        if ($name === '') {
            throw ValidationException::withMessages([
                'desired_name' => 'Enter a valid file name.',
            ]);
        }

        if (preg_match('/^(con|prn|aux|nul|com[1-9]|lpt[1-9])$/i', $name)) {
            $name = '_' . $name;
        }

        return mb_substr($name, 0, 180);
    }

    private function ensureFreeSpace(int $requiredBytes): void
    {
        $disk = Storage::disk('private');
        $disk->makeDirectory('drive_upload_chunks');
        $freeBytes = disk_free_space($disk->path('drive_upload_chunks'));

        if ($freeBytes === false) {
            throw new RuntimeException('Unable to verify free storage space for the upload.');
        }

        if ($freeBytes < $requiredBytes) {
            throw ValidationException::withMessages([
                'file' => 'There is not enough free storage space to safely upload this file.',
            ]);
        }
    }

    private function chunkDirectory(string $uploadId): string
    {
        return 'drive_upload_chunks/' . $uploadId;
    }

    private function iniSizeInBytes(string|false $value): int
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '0' || $value === '-1') {
            return PHP_INT_MAX;
        }

        $unit = strtolower(substr($value, -1));
        $size = (float) $value;
        $multiplier = match ($unit) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };

        return (int) min(PHP_INT_MAX, $size * $multiplier);
    }
}
