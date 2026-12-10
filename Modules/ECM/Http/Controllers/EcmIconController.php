<?php

namespace Modules\ECM\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Modules\ECM\Entities\EcmChoiceLink;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves choice-link icons from the public disk (storage/app/public/ecm/icons).
 *
 * Going through a route instead of /storage/… means the icon shows whether or not
 * public/storage is linked to storage/app/public (in this app it is a plain folder,
 * so Storage::url() pointed at a file the web server could not find), and the URL
 * follows the address the site is served from rather than APP_URL.
 */
class EcmIconController extends Controller
{
    public function show(string $file): BinaryFileResponse
    {
        // The route allows only a bare file name; basename() is a second guard against "../".
        $path = EcmChoiceLink::ICON_DIR . '/' . basename($file);
        $disk = Storage::disk('public');

        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            // Icons never change under a name: a new upload gets a new random name.
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
