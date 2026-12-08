<?php

namespace App\Http\Middleware;

use App\Support\FileLink;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a request that carries a file link (?_fl=<token>, see App\Support\FileLink)
 * as the user who asked for the link, for that one request only.
 *
 * Runs right after StartSession and before BindSessionToUserAgent. Any request
 * carrying the parameter, valid or not, is moved onto a fresh, empty session with
 * its own cookie name first. Whatever session cookie came with it is never read,
 * destroyed or overwritten, so the app stays signed in, and a stolen cookie plus a
 * made-up token gets nothing. A valid token then loads the stored copy of the
 * user's session for this request, and the copy is emptied before the session is
 * saved, so the phone's browser is not left signed in.
 */
class ApplyFileLink
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->query->has(FileLink::PARAM)) {
            return $next($request);
        }

        $token = $request->query(FileLink::PARAM);
        $this->stripToken($request);

        $session = $request->session();
        $session->migrate(false); // new id; the incoming session is left as it was
        $session->setName(config('session.cookie') . '_file_link');
        $session->flush();
        Auth::guard()->forgetUser();

        $link = is_string($token) ? FileLink::find($token) : null;
        // Parsed from the raw query string, as FileLinkController did: the query bag has
        // already been trimmed and had '' turned into null by the global middleware.
        parse_str((string) $request->server->get('QUERY_STRING', ''), $query);

        if ($link === null
            || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || $request->getBaseUrl() . $request->getPathInfo() !== $link['path']
            || $query !== $link['query']) {
            return response('This link has expired. Go back to the Sargam app and tap the file again.', 410)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        $session->put($link['session']);

        try {
            return $next($request);
        } finally {
            $session->flush();
            Auth::guard()->forgetUser();
        }
    }

    /** Hide the token from the route, controllers, fullUrl() and the stored previous URL. */
    private function stripToken(Request $request): void
    {
        $request->query->remove(FileLink::PARAM);
        unset($_GET[FileLink::PARAM]);

        $pairs = explode('&', (string) $request->server->get('QUERY_STRING', ''));
        $kept = array_filter($pairs, fn ($pair) => urldecode(explode('=', $pair, 2)[0]) !== FileLink::PARAM);
        $request->server->set('QUERY_STRING', implode('&', $kept));
    }
}
