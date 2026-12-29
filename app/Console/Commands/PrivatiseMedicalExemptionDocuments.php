<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Move Student Medical Exemption attachments from the public disk (served by the web
 * server to anyone with the link) to the private disk, where only the
 * student.medical.exemption.document route reads them. Same verify-then-delete steps
 * as attachments:migrate-sensitive. Safe to re-run: files already moved are skipped.
 */
class PrivatiseMedicalExemptionDocuments extends Command
{
    protected $signature = 'medical-exemption:privatise-documents {--dry-run : Report what would move without changing storage}';

    protected $description = 'Move Student Medical Exemption attachments from public to private storage';

    private const PREFIX = 'uploads/exemptions/';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = Storage::disk('private');
        $toMove = $alreadyPrivate = $missing = $unsupported = [];

        $stored = DB::table('student_medical_exemption')
            ->whereNotNull('Doc_upload')
            ->where('Doc_upload', '<>', '')
            ->distinct()
            ->orderBy('Doc_upload')
            ->pluck('Doc_upload');

        foreach ($stored as $storedPath) {
            $path = str_replace('\\', '/', (string) $storedPath);
            if (! str_starts_with($path, self::PREFIX) || str_contains($path, "\0") || in_array('..', explode('/', $path), true)) {
                $unsupported[] = $path;
            } elseif ($public->exists($path)) {
                $toMove[] = $path;
            } elseif ($private->exists($path)) {
                $alreadyPrivate[] = $path;
            } else {
                $missing[] = $path;
            }
        }

        foreach ($unsupported as $path) {
            $this->warn("Skipped, unexpected path (not moved): {$path}");
        }
        foreach ($missing as $path) {
            $this->warn("Skipped, file on neither disk: {$path}");
        }

        if ($this->option('dry-run')) {
            $this->info(sprintf('Dry run: %d to move, %d already private, %d missing, %d unexpected path; no files changed.',
                count($toMove), count($alreadyPrivate), count($missing), count($unsupported)));

            return self::SUCCESS;
        }

        foreach ($toMove as $path) {
            $source = $public->get($path);
            $hash = hash('sha256', $source);

            if (! $private->exists($path) || ! hash_equals($hash, hash('sha256', $private->get($path)))) {
                if (! $private->put($path, $source)) {
                    throw new RuntimeException("Could not write private attachment: {$path}");
                }
            }
            if (! hash_equals($hash, hash('sha256', $private->get($path)))) {
                throw new RuntimeException("Private attachment verification failed: {$path}");
            }
            if (! $public->delete($path)) {
                throw new RuntimeException("Could not remove public attachment: {$path}");
            }
        }

        $this->info(sprintf('Moved and verified %d attachment(s); %d already private, %d missing, %d unexpected path.',
            count($toMove), count($alreadyPrivate), count($missing), count($unsupported)));

        return self::SUCCESS;
    }
}
