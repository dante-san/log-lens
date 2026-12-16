<?php

namespace Laxmidhar\LogLens\Http\Controllers;

use Illuminate\Routing\Controller;

class AssetController extends Controller
{
    /**
     * Only these files can be served. Name => [path inside public/, content type].
     */
    public const FILES = [
        'loglens.css' => ['css/loglens.css', 'text/css; charset=UTF-8'],
        'loglens.js' => ['js/loglens.js', 'application/javascript; charset=UTF-8'],
        'mark.png' => ['images/mark.png', 'image/png'],
        'favicon.ico' => ['images/favicon.ico', 'image/x-icon'],
        'Outfit-Regular.ttf' => ['fonts/Outfit-Regular.ttf', 'font/ttf'],
        'Outfit-SemiBold.ttf' => ['fonts/Outfit-SemiBold.ttf', 'font/ttf'],
        'JetBrainsMono-Regular.ttf' => ['fonts/JetBrainsMono-Regular.ttf', 'font/ttf'],
    ];

    public function __invoke(string $file)
    {
        abort_unless(isset(self::FILES[$file]), 404);

        [$relative, $type] = self::FILES[$file];
        $path = self::path($relative);
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * Versioned address of an asset, so browsers fetch a fresh copy after each update.
     */
    public static function url(string $file): string
    {
        $path = self::path(self::FILES[$file][0]);
        $version = is_file($path) ? substr(md5((string) filemtime($path) . filesize($path)), 0, 10) : '0';

        return route('loglens.asset', ['file' => $file, 'v' => $version]);
    }

    private static function path(string $relative): string
    {
        return dirname(__DIR__, 3) . '/public/' . $relative;
    }
}
