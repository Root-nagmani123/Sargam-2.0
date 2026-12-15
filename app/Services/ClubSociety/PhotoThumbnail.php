<?php

namespace App\Services\ClubSociety;

/**
 * NF-06: listing photos are compressed to at most 200 KB and stored once.
 *
 * The thumbnail of a public-disk photo lives at storage/ob_thumbs/<hash>.jpg, where the
 * hash covers the path, size and modification time, so a replaced photo gets a new
 * thumbnail and an unchanged one is never encoded twice. The original is untouched: the
 * appointment order keeps embedding it at print resolution (photoFile).
 *
 * Encoding needs GD. Without it, or past the per-request budget, the original is served,
 * so a listing never waits on more than BUDGET encodes; `php artisan
 * club-society:photo-thumbnails` encodes the rest ahead of time.
 *
 * BUDGET is held to 12 for NF-04 (a screen within 2 s): one encode of a 400 KB photo took
 * about 84 ms, so 12 add about 1 s to a cold House screen (0.73 s for 600 OTs on the
 * local copy); 25 added about 2.1 s and took that screen to 2.81 s.
 */
class PhotoThumbnail
{
    public const DIR       = 'ob_thumbs';
    public const MAX_BYTES = 200 * 1024;
    public const WIDTH     = 240;
    public const HEIGHT    = 300;
    public const BUDGET    = 12;

    private static int $encoded = 0;

    /** Public URL of the listing photo: the thumbnail when there is one, else the original. */
    public static function url(string $relative): string
    {
        $thumb = self::ensure($relative, false);

        return asset('storage/' . ($thumb ?? $relative));
    }

    /**
     * The thumbnail's public-disk path, encoding it when missing (within the request budget
     * unless $force). Null when it cannot be made: then the caller serves the original.
     */
    public static function ensure(string $relative, bool $force = true): ?string
    {
        $source = public_path('storage/' . $relative);
        if (! is_file($source)) {
            return null;
        }

        $stat = @stat($source);
        $name = self::DIR . '/' . sha1($relative . '|' . ($stat['size'] ?? 0) . '|' . ($stat['mtime'] ?? 0)) . '.jpg';
        $file = public_path('storage/' . $name);
        if (is_file($file)) {
            return $name;
        }

        // A small photo is already within the listing budget: serve it as it is.
        if (($stat['size'] ?? PHP_INT_MAX) <= self::MAX_BYTES && ! $force) {
            return null;
        }
        if (! function_exists('imagecreatefromstring') || (! $force && self::$encoded >= self::BUDGET)) {
            return null;
        }
        self::$encoded++;

        return self::encode($source, $file) ? $name : null;
    }

    private static function encode(string $source, string $target): bool
    {
        $raw = @file_get_contents($source);
        $img = $raw !== false ? @imagecreatefromstring($raw) : false;
        if (! $img) {
            return false;
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::WIDTH / max(1, $w), self::HEIGHT / max(1, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // flatten transparency
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);

        $bytes = null;
        foreach ([82, 70, 55, 40] as $quality) {
            ob_start();
            imagejpeg($out, null, $quality);
            $bytes = ob_get_clean();
            if (strlen($bytes) <= self::MAX_BYTES) {
                break;
            }
        }
        imagedestroy($out);
        if ($bytes === null || strlen($bytes) > self::MAX_BYTES) {
            return false;
        }

        if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
            return false;
        }
        // Write then rename, so a concurrent request never serves half a file.
        $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';

        return @file_put_contents($tmp, $bytes) !== false && @rename($tmp, $target);
    }
}
