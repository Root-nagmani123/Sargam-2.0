<?php

namespace Modules\FilesDrive\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\FilesDrive\DataTables\DriveCategoryDataTable;
use Modules\FilesDrive\DataTables\DriveCategoryFileDataTable;
use Modules\FilesDrive\DataTables\DriveCategoryFileLogDataTable;
use Modules\FilesDrive\Entities\DriveCategoryFile;
use Modules\FilesDrive\Entities\DriveCategoryFileLog;
use Modules\FilesDrive\Entities\DriveCategory;
use Modules\FilesDrive\Entities\DriveUploadSession;
use Modules\FilesDrive\Services\DriveFileOptimizer;
use Modules\FilesDrive\Services\DriveFileUploadService;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Closure;
use Throwable;

class DriveCategoryController extends Controller
{
    public function index(Request $request, DriveCategoryDataTable $dataTable)
    {
        if ($request->ajax()) {
            return $dataTable->make();
        }

        return view('filesdrive::drive-categories.index', [
            'statuses' => DriveCategory::STATUSES,
        ]);
    }

    public function createFiles(DriveCategory $driveCategory, DriveFileUploadService $uploads)
    {
        abort_unless($driveCategory->status === DriveCategory::STATUS_ACTIVE, 403, 'Files can only be uploaded to active categories.');
        $uploads->pruneExpiredUploads();

        return view('filesdrive::drive-categories.files.create', [
            'driveCategory' => $driveCategory,
            'maxFileSize' => DriveFileUploadService::MAX_FILE_SIZE_BYTES,
        ]);
    }

    public function viewFiles(
        Request $request,
        DriveCategory $driveCategory,
        DriveCategoryFileDataTable $dataTable
    ) {
        if ($request->ajax()) {
            return $dataTable->make($driveCategory);
        }

        return view('filesdrive::drive-categories.files.index', [
            'driveCategory' => $driveCategory,
        ]);
    }

    public function viewFileActivity(
        Request $request,
        DriveCategory $driveCategory,
        DriveCategoryFileLogDataTable $dataTable
    ) {
        if ($request->ajax()) {
            return $dataTable->make($driveCategory);
        }

        return view('filesdrive::drive-categories.files.activity', [
            'driveCategory' => $driveCategory,
        ]);
    }

    public function startFileUpload(Request $request, DriveCategory $driveCategory, DriveFileUploadService $uploads)
    {
        $this->employeeId($request);
        $data = $request->validate([
            'original_name' => ['required', 'string', 'max:255'],
            'desired_name' => ['required', 'string', 'max:200'],
            'file_size' => ['required', 'integer', 'min:1', 'max:' . DriveFileUploadService::MAX_FILE_SIZE_BYTES],
            'original_size' => ['required', 'integer', 'min:1', 'max:' . DriveFileUploadService::MAX_FILE_SIZE_BYTES],
            'is_compressed' => ['required', 'boolean'],
            'mime_type' => ['nullable', 'string', 'max:255'],
        ]);

        $upload = $uploads->start($driveCategory, $request->user()->getKey(), $data);
        $routeParameters = [
            'driveCategory' => $driveCategory,
            'uploadSession' => $upload,
        ];

        return response()->json([
            'upload_id' => $upload->getKey(),
            'chunk_size' => $upload->chunk_size,
            'total_chunks' => $upload->total_chunks,
            'chunk_url' => route('file-drive.drive-categories.files.uploads.chunk', $routeParameters),
            'complete_url' => route('file-drive.drive-categories.files.uploads.complete', $routeParameters),
            'cancel_url' => route('file-drive.drive-categories.files.uploads.cancel', $routeParameters),
        ]);
    }

    public function uploadFileChunk(
        Request $request,
        DriveCategory $driveCategory,
        DriveUploadSession $uploadSession,
        DriveFileUploadService $uploads
    ) {
        $data = $request->validate([
            'chunk_index' => ['required', 'integer', 'min:0', 'max:' . max(0, $uploadSession->total_chunks - 1)],
            'chunk' => ['required', 'file', 'max:' . (int) ceil($uploadSession->chunk_size / 1024)],
        ]);

        $uploads->storeChunk(
            $driveCategory,
            $uploadSession,
            $request->user()->getKey(),
            (int) $data['chunk_index'],
            $request->file('chunk')
        );

        return response()->json(['chunk_index' => (int) $data['chunk_index']]);
    }

    public function completeFileUpload(
        Request $request,
        DriveCategory $driveCategory,
        DriveUploadSession $uploadSession,
        DriveFileUploadService $uploads,
        DriveFileOptimizer $optimizer
    ) {
        // Large PDFs can take longer than PHP's default execution limit to optimize.
        set_time_limit(0);

        $result = $uploads->complete(
            $driveCategory,
            $uploadSession,
            $request->user()->getKey(),
            $this->employeeId($request),
            $optimizer
        );
        $file = $result['file'];

        return response()->json([
            'message' => 'File uploaded successfully.',
            'file_id' => $file->getKey(),
            'file_name' => $file->file_name,
            'compressed' => $file->storage_compressed,
            'optimized' => $result['optimized'],
            'optimization_message' => $result['optimization_message'],
            'file_size' => $file->file_size,
        ]);
    }

    public function cancelFileUpload(
        Request $request,
        DriveCategory $driveCategory,
        DriveUploadSession $uploadSession,
        DriveFileUploadService $uploads
    ) {
        $uploads->cancel($driveCategory, $uploadSession, $request->user()->getKey());

        return response()->json(['message' => 'Upload cancelled.']);
    }

    public function downloadFile(DriveCategory $driveCategory, DriveCategoryFile $driveCategoryFile)
    {
        $this->assertFileInCategory($driveCategory, $driveCategoryFile);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($driveCategoryFile->storage_path), 404, 'The file could not be found.');

        $headers = [
            'Content-Type' => $driveCategoryFile->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($driveCategoryFile->storage_compressed) {
            $headers['Content-Length'] = $driveCategoryFile->file_size;

            return response()->streamDownload(
                $this->decompressedFileStream($driveCategoryFile),
                $driveCategoryFile->file_name,
                $headers
            );
        }

        return $disk->download($driveCategoryFile->storage_path, $driveCategoryFile->file_name, $headers);
    }

    public function previewFile(DriveCategory $driveCategory, DriveCategoryFile $driveCategoryFile)
    {
        $this->assertFileInCategory($driveCategory, $driveCategoryFile);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($driveCategoryFile->storage_path), 404, 'The file could not be found.');

        $previewableTypes = [
            'application/pdf',
            'image/avif',
            'image/bmp',
            'image/gif',
            'image/jpeg',
            'image/png',
            'image/webp',
        ];
        if (! in_array($driveCategoryFile->mime_type, $previewableTypes, true)) {
            return $this->downloadFile($driveCategory, $driveCategoryFile);
        }

        if ($driveCategoryFile->storage_compressed) {
            return response()->stream($this->decompressedFileStream($driveCategoryFile), 200, [
                'Content-Type' => $driveCategoryFile->mime_type,
                'Content-Length' => $driveCategoryFile->file_size,
                'Content-Disposition' => $this->inlineDisposition($driveCategoryFile),
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->file($disk->path($driveCategoryFile->storage_path), [
            'Content-Type' => $driveCategoryFile->mime_type,
            'Content-Disposition' => $this->inlineDisposition($driveCategoryFile),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyFile(
        Request $request,
        DriveCategory $driveCategory,
        DriveCategoryFile $driveCategoryFile
    ) {
        $this->assertFileInCategory($driveCategory, $driveCategoryFile);
        $employeeId = $this->employeeId($request);
        $disk = Storage::disk('private');
        $trashPath = 'drive_file_trash/' . Str::uuid();
        $disk->makeDirectory('drive_file_trash');
        $originalPath = null;

        try {
            DB::transaction(function () use (
                $driveCategory,
                $driveCategoryFile,
                $employeeId,
                $disk,
                $trashPath,
                &$originalPath
            ) {
                $file = DriveCategoryFile::query()
                    ->whereKey($driveCategoryFile->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->assertFileInCategory($driveCategory, $file);

                $originalPath = $file->storage_path;
                // A record whose file is already gone can still be removed
                if (! $disk->exists($originalPath)) {
                    $this->logMissingFile($file);
                } elseif (! $disk->move($originalPath, $trashPath)) {
                    throw new \RuntimeException('Unable to stage the file for deletion.');
                }

                DriveCategoryFileLog::create([
                    'drive_category_id' => $driveCategory->getKey(),
                    'drive_category_name' => $driveCategory->drive_name,
                    'drive_category_file_id' => $file->getKey(),
                    'file_name' => $file->file_name,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'file_size' => $file->file_size,
                    'action' => DriveCategoryFileLog::ACTION_DELETED,
                    'employee_id' => $employeeId,
                ]);
                $file->delete();
            });
        } catch (Throwable $exception) {
            if ($originalPath !== null) {
                try {
                    if ($disk->exists($trashPath) && ! $disk->move($trashPath, $originalPath)) {
                        Log::critical('A deleted drive file could not be restored after its database transaction failed.', [
                            'file_id' => $driveCategoryFile->getKey(),
                            'original_path' => $originalPath,
                            'trash_path' => $trashPath,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                } catch (Throwable $restoreException) {
                    Log::critical('A deleted drive file could not be restored after its database transaction failed.', [
                        'file_id' => $driveCategoryFile->getKey(),
                        'original_path' => $originalPath,
                        'trash_path' => $trashPath,
                        'error' => $restoreException->getMessage(),
                    ]);
                }
            }

            throw $exception;
        }

        try {
            if (! $disk->delete($trashPath)) {
                Log::warning('A deleted drive file remains in temporary storage.', [
                    'file_id' => $driveCategoryFile->getKey(),
                    'trash_path' => $trashPath,
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('A deleted drive file remains in temporary storage.', [
                'file_id' => $driveCategoryFile->getKey(),
                'trash_path' => $trashPath,
                'error' => $exception->getMessage(),
            ]);
        }

        if ($originalPath !== null && ! $disk->exists($originalPath)) {
            $fileDirectory = dirname($originalPath);
            try {
                if ($disk->allFiles($fileDirectory) === [] && ! $disk->deleteDirectory($fileDirectory)) {
                    Log::warning('An empty drive file directory could not be removed.', [
                        'file_id' => $driveCategoryFile->getKey(),
                        'directory' => $fileDirectory,
                    ]);
                }
            } catch (Throwable $exception) {
                Log::warning('An empty drive file directory could not be removed.', [
                    'file_id' => $driveCategoryFile->getKey(),
                    'directory' => $fileDirectory,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'File deleted successfully.']);
        }

        return redirect()->route('file-drive.drive-categories.files.index', $driveCategory)
            ->with('success', 'File deleted successfully.');
    }

    public function destroyFiles(Request $request, DriveCategory $driveCategory)
    {
        $data = $request->validate([
            'file_ids' => ['required', 'array', 'min:1', 'max:500'],
            'file_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $fileIds = array_map('intval', $data['file_ids']);
        $employeeId = $this->employeeId($request);
        $disk = Storage::disk('private');
        $trashDirectory = 'drive_file_trash/' . Str::uuid();
        $disk->makeDirectory($trashDirectory);
        $staged = [];

        try {
            DB::transaction(function () use ($driveCategory, $fileIds, $employeeId, $disk, $trashDirectory, &$staged) {
                $files = DriveCategoryFile::query()
                    ->where('drive_category_id', $driveCategory->getKey())
                    ->whereIn('id', $fileIds)
                    ->lockForUpdate()
                    ->get();

                if ($files->count() !== count($fileIds)) {
                    throw ValidationException::withMessages([
                        'file_ids' => 'One or more selected files are no longer available in this category.',
                    ]);
                }

                foreach ($files as $file) {
                    $originalPath = $file->storage_path;
                    $trashPath = $trashDirectory . '/' . $file->getKey();
                    if (! $disk->exists($originalPath)) {
                        $this->logMissingFile($file);
                    } elseif (! $disk->move($originalPath, $trashPath)) {
                        throw new \RuntimeException('Unable to stage a selected file for deletion.');
                    }
                    if ($disk->exists($trashPath)) {
                        $staged[$file->getKey()] = [
                            'file' => $file,
                            'original_path' => $originalPath,
                            'trash_path' => $trashPath,
                        ];
                    }

                    DriveCategoryFileLog::create([
                        'drive_category_id' => $driveCategory->getKey(),
                        'drive_category_name' => $driveCategory->drive_name,
                        'drive_category_file_id' => $file->getKey(),
                        'file_name' => $file->file_name,
                        'original_name' => $file->original_name,
                        'mime_type' => $file->mime_type,
                        'file_size' => $file->file_size,
                        'action' => DriveCategoryFileLog::ACTION_DELETED,
                        'employee_id' => $employeeId,
                    ]);
                    $file->delete();
                }
            });
        } catch (Throwable $exception) {
            foreach ($staged as $fileId => $item) {
                try {
                    if ($disk->exists($item['trash_path']) && ! $disk->move($item['trash_path'], $item['original_path'])) {
                        Log::critical('A bulk-deleted drive file could not be restored after its transaction failed.', [
                            'file_id' => $fileId,
                            'original_path' => $item['original_path'],
                            'trash_path' => $item['trash_path'],
                            'error' => $exception->getMessage(),
                        ]);
                    }
                } catch (Throwable $restoreException) {
                    Log::critical('A bulk-deleted drive file could not be restored after its transaction failed.', [
                        'file_id' => $fileId,
                        'original_path' => $item['original_path'],
                        'trash_path' => $item['trash_path'],
                        'error' => $restoreException->getMessage(),
                    ]);
                }
            }
            $disk->deleteDirectory($trashDirectory);
            throw $exception;
        }

        foreach ($staged as $fileId => $item) {
            try {
                if (! $disk->delete($item['trash_path'])) {
                    Log::warning('A bulk-deleted drive file remains in temporary storage.', [
                        'file_id' => $fileId,
                        'trash_path' => $item['trash_path'],
                    ]);
                }
            } catch (Throwable $exception) {
                Log::warning('A bulk-deleted drive file remains in temporary storage.', [
                    'file_id' => $fileId,
                    'trash_path' => $item['trash_path'],
                    'error' => $exception->getMessage(),
                ]);
            }

            try {
                $fileDirectory = dirname($item['original_path']);
                if ($disk->allFiles($fileDirectory) === [] && ! $disk->deleteDirectory($fileDirectory)) {
                    Log::warning('An empty drive file directory could not be removed after bulk deletion.', [
                        'file_id' => $fileId,
                        'directory' => $fileDirectory,
                    ]);
                }
            } catch (Throwable $exception) {
                Log::warning('An empty drive file directory could not be removed after bulk deletion.', [
                    'file_id' => $fileId,
                    'directory' => dirname($item['original_path']),
                    'error' => $exception->getMessage(),
                ]);
            }
        }
        try {
            $disk->deleteDirectory($trashDirectory);
        } catch (Throwable $exception) {
            Log::warning('A bulk-delete trash directory could not be removed.', [
                'directory' => $trashDirectory,
                'error' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => count($fileIds) . ' file' . (count($fileIds) === 1 ? '' : 's') . ' deleted successfully.',
        ]);
    }

    public function store(Request $request)
    {
        DriveCategory::create($this->validatedData($request));

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Drive category created successfully.']);
        }

        return redirect()->route('file-drive.drive-categories.index')
            ->with('success', 'Drive category created successfully.');
    }

    public function update(Request $request, DriveCategory $driveCategory)
    {
        $driveCategory->update($this->validatedData($request, $driveCategory));

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Drive category updated successfully.']);
        }

        return redirect()->route('file-drive.drive-categories.index')
            ->with('success', 'Drive category updated successfully.');
    }

    public function destroy(Request $request, DriveCategory $driveCategory, DriveFileUploadService $uploads)
    {
        $uploads->pruneExpiredUploads();
        if ($driveCategory->files()->exists()) {
            $message = 'This category contains files. Please contact an administrator to delete this category.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()->route('file-drive.drive-categories.index')
                ->with('error', $message);
        }
        if ($driveCategory->uploadSessions()->exists()) {
            $message = 'An upload is in progress for this category. Try deleting it again later.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 409);
            }

            return redirect()->route('file-drive.drive-categories.index')
                ->with('error', $message);
        }

        $driveCategory->delete();

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Drive category deleted successfully.']);
        }

        return redirect()->route('file-drive.drive-categories.index')
            ->with('success', 'Drive category deleted successfully.');
    }

    private function assertFileInCategory(DriveCategory $category, DriveCategoryFile $file): void
    {
        abort_unless((string) $file->drive_category_id === (string) $category->getKey(), 404);
        abort_unless(
            str_starts_with($file->storage_path, 'drive_files/' . $category->getKey() . '/'),
            404
        );
    }

    private function logMissingFile(DriveCategoryFile $file): void
    {
        Log::warning('A drive file record was deleted although its file was already missing from storage.', [
            'file_id' => $file->getKey(),
            'storage_path' => $file->storage_path,
        ]);
    }

    /** The plain fallback name must be ASCII without "%"; browsers show the real name. */
    private function inlineDisposition(DriveCategoryFile $file): string
    {
        $fallback = str_replace('%', '', Str::ascii($file->file_name));

        return HeaderUtils::makeDisposition('inline', $file->file_name, $fallback ?: 'file');
    }

    private function employeeId(Request $request): int
    {
        $employeeId = $request->user()->user_id;
        abort_unless(is_numeric($employeeId) && (int) $employeeId > 0, 403, 'Your account is not linked to an employee record.');

        return (int) $employeeId;
    }

    private function decompressedFileStream(DriveCategoryFile $file): Closure
    {
        $path = Storage::disk('private')->path($file->storage_path);
        $expectedSize = $file->file_size;

        return function () use ($path, $expectedSize): void {
            $stream = gzopen($path, 'rb');
            if ($stream === false) {
                throw new \RuntimeException('Unable to open the compressed file.');
            }

            $bytesWritten = 0;
            try {
                while (! gzeof($stream)) {
                    $chunk = gzread($stream, 1048576);
                    if ($chunk === false) {
                        throw new \RuntimeException('Unable to decompress the stored file.');
                    }

                    if ($chunk !== '') {
                        $bytesWritten += strlen($chunk);
                        echo $chunk;
                        flush();
                    }
                }
            } finally {
                gzclose($stream);
            }

            if ($bytesWritten !== $expectedSize) {
                throw new \RuntimeException('The decompressed file size does not match its stored metadata.');
            }
        };
    }

    private function validatedData(Request $request, ?DriveCategory $driveCategory = null): array
    {
        $uniqueName = Rule::unique(DriveCategory::TABLE, 'drive_name');
        if ($driveCategory) {
            $uniqueName->ignore($driveCategory->getKey());
        }

        return $request->validate([
            'drive_name' => ['required', 'string', 'max:150', $uniqueName],
            'status' => ['required', Rule::in(array_keys(DriveCategory::STATUSES))],
        ]);
    }
}
