<?php

namespace App\Console\Commands;

use App\Services\ClubSociety\PhotoThumbnail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * NF-06: encode the listing thumbnail (at most 200 KB) of every OT and staff photo ahead
 * of time, so the first view of a 600-OT list does not fall back to originals. Safe to
 * re-run: a photo whose thumbnail exists is skipped.
 */
class ClubSocietyPhotoThumbnails extends Command
{
    protected $signature = 'club-society:photo-thumbnails';

    protected $description = 'Encode the compressed listing photos of OTs and staff (Club/ Society, NF-06)';

    public function handle(): int
    {
        if (! function_exists('imagecreatefromstring')) {
            $this->error('The GD extension is not loaded; listings keep serving the original photos.');

            return self::FAILURE;
        }

        $paths = DB::table('student_master')->whereNotNull('photo_path')->pluck('photo_path')
            ->merge(DB::table('employee_master')->whereNotNull('profile_picture')->pluck('profile_picture'))
            ->map(fn ($p) => ltrim(trim((string) $p), '/'))
            ->filter(fn ($p) => $p !== '' && ! str_contains($p, '..'))
            ->unique();

        $made = $missing = $failed = 0;
        foreach ($paths as $path) {
            if (! is_file(public_path('storage/' . $path))) {
                $missing++;
                continue;
            }
            PhotoThumbnail::ensure($path) ? $made++ : $failed++;
        }

        $this->info("Thumbnails ready: {$made}; photo not on disk: {$missing}; could not encode: {$failed}.");

        return self::SUCCESS;
    }
}
