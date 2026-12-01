<?php

namespace Omr\Http\Controllers;

use Illuminate\Routing\Controller;

/**
 * Added for Sargam (not in the OMR app): serves the module's own files from omr/public
 * (uploader.js, omr-scoped.css, sheet images), since only Sargam's public/ is web-served.
 */
class AssetController extends Controller
{
    private const TYPES = ['js' => 'application/javascript', 'css' => 'text/css', 'jpg' => 'image/jpeg', 'png' => 'image/png'];

    public function __invoke(string $path)
    {
        $root = realpath(dirname(__DIR__, 2).'/public');
        $file = realpath($root.'/'.$path);
        $type = self::TYPES[strtolower(pathinfo((string) $file, PATHINFO_EXTENSION))] ?? null;
        abort_unless($file && $type && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        return response()->file($file, ['Content-Type' => $type, 'Cache-Control' => 'private, max-age=86400']);
    }
}
