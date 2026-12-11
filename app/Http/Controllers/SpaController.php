<?php

namespace App\Http\Controllers;

use App\Http\Resources\InstallationResource;
use App\Models\Installation;
use App\Models\User;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Response;

/**
 * The one entry for every UI route: an HTML page that loads the SPA, and
 * nothing else. No Blade and no user data; the SPA asks the API who is signed
 * in. The one exception is the signed-in person's colour mode and theme, on `<html>`, so
 * a page never flashes the wrong look while the SPA loads (settings, not content).
 * It does carry the installation's brand, which is not personal and must
 * show before anyone signs in: the set colours as a style block (no flash of
 * the default look) and the brand as JSON for the SPA (`#installation`). The asset tags come from Laravel's Vite helper so the dev server (HMR)
 * and the built manifest both work. `no-store` keeps the browser from showing a
 * stored copy (back/forward, a restored tab) without asking the server.
 */
class SpaController extends Controller
{
    /** The browser chrome's colour: each theme's page colour, light and dark. */
    private const THEME_COLOURS = [
        'original' => ['light' => '#fbfbfa', 'dark' => '#14110f'],
        '2027' => ['light' => '#edfdf5', 'dark' => '#120a1f'],
    ];

    public function __invoke(Vite $vite): Response
    {
        // Restore a remembered sign-in: asking the web guard for its user logs
        // the visitor back in from the remember cookie when the session has
        // expired, so the SPA's first API call finds a session again.
        $user = auth()->guard('web')->user();
        $mode = $user instanceof User && $user->colour_mode === 'dark' ? 'dark' : 'light';
        $theme = $user instanceof User && $user->theme === '2027' ? '2027' : 'original';
        $themeColour = self::THEME_COLOURS[$theme][$mode];

        $assets = $vite(['resources/css/app.css', 'resources/dashboard/app.js'])->toHtml();
        $brand = $this->brand(Installation::current());

        $html = <<<HTML
            <!DOCTYPE html>
            <html lang="en" data-colour-mode="{$mode}" data-theme="{$theme}">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>Memrego</title>
                <link rel="icon" href="/favicon.ico" sizes="any">
                <link rel="manifest" href="/manifest.webmanifest">
                <meta name="theme-color" content="{$themeColour}">
                <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
                <meta name="mobile-web-app-capable" content="yes">
                <meta name="apple-mobile-web-app-capable" content="yes">
                <meta name="apple-mobile-web-app-title" content="Memrego">
                {$assets}
                {$brand}
            </head>
            <body>
                <div id="app"></div>
            </body>
            </html>
            HTML;

        return response($html)->header('Cache-Control', 'no-store, private');
    }

    /**
     * The brand for the page head. The colours are validated hex, so they go
     * into the CSS as they are; `html:root` outranks app.css's `:root`
     * whichever loads last (Vite injects the CSS late in development).
     */
    private function brand(Installation $installation): string
    {
        $present = (new InstallationResource($installation))->resolve();
        $json = json_encode($present, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $tags = '<script type="application/json" id="installation">'.$json.'</script>';

        $palette = $installation->colours();
        if ($palette !== []) {
            $rules = collect($palette)->map(fn (string $hex, string $name) => "--{$name}:{$hex}")->implode(';');
            $tags = '<style id="brand">html:root{'.$rules.'}</style>'.$tags;
        }

        return $tags;
    }
}
