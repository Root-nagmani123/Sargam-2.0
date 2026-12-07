<?php

namespace App\Http\Controllers;

use App\Support\FileLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Issues the short-lived links the Android app uses to open a protected file in
 * the phone's browser. See App\Support\FileLink.
 */
class FileLinkController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $url = $request->input('url');
        $parts = is_string($url) && strlen($url) <= 4096 ? parse_url($url) : false;

        if (! is_array($parts) || ! isset($parts['host'], $parts['path'])) {
            return response()->json(['message' => 'Invalid link.'], 422);
        }

        // Only this site's own URLs: the link carries the user's session.
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (strcasecmp($host, $request->getHttpHost()) !== 0) {
            return response()->json(['message' => 'Invalid link.'], 422);
        }

        parse_str($parts['query'] ?? '', $query);

        if (array_key_exists(FileLink::PARAM, $query)
            || ! FileLink::matches($parts['path'] . '?' . ($parts['query'] ?? ''))) {
            return response()->json(['message' => 'Only files and print views can be opened this way.'], 422);
        }

        $token = FileLink::issue($parts['path'], $query, $request->session()->all());

        $base = strtok($url, '#');
        $separator = str_contains($base, '?') ? '&' : '?';

        return response()->json([
            'url' => $base . $separator . FileLink::PARAM . '=' . $token,
            'expires_in' => FileLink::TTL_MINUTES * 60,
        ]);
    }
}
