<?php

namespace Laxmidhar\LogLens\Support;

class Editor
{
    /**
     * Link formats for editors that open files from a URL. %path and %line are filled in.
     */
    public const FORMATS = [
        'phpstorm' => 'phpstorm://open?file=%path&line=%line',
        'idea' => 'idea://open?file=%path&line=%line',
        'vscode' => 'vscode://file/%path:%line',
        'vscodium' => 'vscodium://file/%path:%line',
        'cursor' => 'cursor://file/%path:%line',
        'windsurf' => 'windsurf://file/%path:%line',
        'zed' => 'zed://file/%path:%line',
        'sublime' => 'subl://open?url=file://%path&line=%line',
        'atom' => 'atom://core/open/file?filename=%path&line=%line',
        'nova' => 'nova://open?path=%path&line=%line',
    ];

    /**
     * Link that opens a file at a line in the editor named in config('loglens.editor'), or null.
     */
    public static function url(?string $file, ?int $line): ?string
    {
        $editor = config('loglens.editor');
        if (!is_string($editor) || $editor === '' || $file === null || $file === '') {
            return null;
        }

        $format = self::FORMATS[strtolower($editor)] ?? (str_contains($editor, '%path') ? $editor : null);
        if ($format === null) {
            return null;
        }

        $path = self::localPath($file);
        $encoded = str_replace(['%', ' ', '#', '?', '&'], ['%25', '%20', '%23', '%3F', '%26'], $path);

        return str_replace(['%path', '%line'], [$encoded, (string) ($line ?? 1)], $format);
    }

    /**
     * Path on your machine when the app runs somewhere else (Docker, Sail, a VM).
     */
    public static function localPath(string $file): string
    {
        $remote = config('loglens.editor_remote_path');
        $local = config('loglens.editor_local_path');
        $file = str_replace('\\', '/', $file);

        if (is_string($remote) && $remote !== '' && is_string($local) && $local !== '') {
            $remote = rtrim(str_replace('\\', '/', $remote), '/');
            if (str_starts_with($file, $remote . '/')) {
                return rtrim(str_replace('\\', '/', $local), '/') . substr($file, strlen($remote));
            }
        }

        return $file;
    }

    /**
     * Path relative to the project folder, for display.
     */
    public static function shortPath(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $base = rtrim(str_replace('\\', '/', base_path()), '/') . '/';

        return str_starts_with($file, $base) ? substr($file, strlen($base)) : $file;
    }
}
