<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Public information pages (no sign-in): /support, /deletion-account, /privacy-policy.
 * Each is a self-contained HTML file built from resources/static-pages/src (see build.php there),
 * served as it is so the same file can also be uploaded on its own.
 */
class PublicPageController extends Controller
{
    public const PAGES = ['support', 'deletion-account', 'privacy-policy'];

    public function show(string $page): Response
    {
        abort_unless(in_array($page, self::PAGES, true), 404);

        return self::page($page);
    }

    public static function page(string $page): Response
    {
        return response(file_get_contents(resource_path("static-pages/{$page}.html")), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
