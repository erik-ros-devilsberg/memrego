<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Vite;
use Illuminate\Http\Response;

/**
 * The one entry for every UI route: an HTML page that loads the SPA, and
 * nothing else. No Blade and no user data; the SPA asks the API who is signed
 * in. The asset tags come from Laravel's Vite helper so the dev server (HMR)
 * and the built manifest both work. `no-store` keeps the browser from showing a
 * stored copy (back/forward, a restored tab) without asking the server.
 */
class SpaController extends Controller
{
    public function __invoke(Vite $vite): Response
    {
        // Restore a remembered sign-in: asking the web guard for its user logs
        // the visitor back in from the remember cookie when the session has
        // expired, so the SPA's first API call finds a session again.
        auth()->guard('web')->user();

        $assets = $vite(['resources/css/app.css', 'resources/dashboard/app.js'])->toHtml();

        $html = <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>Memrego</title>
                <link rel="icon" href="/favicon.ico" sizes="any">
                <link rel="manifest" href="/manifest.webmanifest">
                <meta name="theme-color" content="#fbfbfa">
                <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
                <meta name="mobile-web-app-capable" content="yes">
                <meta name="apple-mobile-web-app-capable" content="yes">
                <meta name="apple-mobile-web-app-title" content="Memrego">
                {$assets}
            </head>
            <body>
                <div id="app"></div>
            </body>
            </html>
            HTML;

        return response($html)->header('Cache-Control', 'no-store, private');
    }
}
