<?php

namespace Laxmidhar\LogLens\Services;

use Illuminate\Support\Str;

/**
 * Finds the log files Log Lens may show, in one or more folders and their subfolders.
 *
 * Every file has an id used in links:
 *   - "laravel.log" or "daily/laravel-2026-02-23.log" for files in the first folder (as in 1.x links),
 *   - "nginx:access.log" for files in other folders, where "nginx" comes from the folder's label.
 *
 * Only files in this list can be read, downloaded, emptied or deleted.
 */
class LogFiles
{
    /**
     * File names that count as logs: .log, .txt and rotated copies such as access.log.1.
     */
    public const NAME_PATTERN = '/\.(log|txt)(\.\d+)?$/i';

    /**
     * @var array<int, array<string, mixed>>|null
     */
    private ?array $files = null;

    /**
     * The folders to look in.
     *
     * @return array<int, array{key: string, label: string, path: string}>
     */
    public function roots(): array
    {
        $configured = config('loglens.paths');
        $paths = is_array($configured) && $configured !== [] ? $configured : [storage_path('logs')];

        $roots = [];
        $used = [];
        foreach ($paths as $label => $path) {
            $path = rtrim(str_replace('\\', '/', (string) $path), '/');
            if ($path === '') {
                continue;
            }

            $label = is_string($label) && $label !== '' ? $label : basename($path);

            // The first folder keeps plain ids, so links from 1.x keep working.
            $key = '';
            if ($roots !== []) {
                $key = Str::slug($label) ?: 'folder';
                $base = $key;
                for ($i = 2; isset($used[$key]); $i++) {
                    $key = $base . '-' . $i;
                }
                $used[$key] = true;
            }

            $roots[] = ['key' => $key, 'label' => $label, 'path' => $path];
        }

        return $roots;
    }

    /**
     * The folder uploads go to: the first one.
     */
    public function uploadPath(): string
    {
        return $this->roots()[0]['path'] ?? storage_path('logs');
    }

    /**
     * All log files, newest first.
     *
     * @return array<int, array{id: string, path: string, name: string, folder: string, root: string, size: int, modified: int}>
     */
    public function all(): array
    {
        if ($this->files !== null) {
            return $this->files;
        }

        $depth = config('loglens.subfolders', true) ? max(0, (int) config('loglens.subfolder_depth', 3)) : 0;
        $limit = max(1, (int) config('loglens.max_files', 1000));

        $files = [];
        foreach ($this->roots() as $root) {
            if (!is_dir($root['path'])) {
                continue;
            }

            foreach ($this->scan($root['path'], '', $depth) as $relative) {
                $path = $root['path'] . '/' . $relative;
                $folder = str_contains($relative, '/') ? dirname($relative) : '';

                $files[] = [
                    'id' => ($root['key'] !== '' ? $root['key'] . ':' : '') . $relative,
                    'path' => $path,
                    'name' => basename($relative),
                    'folder' => $folder,
                    'root' => $root['label'],
                    'size' => (int) @filesize($path),
                    'modified' => (int) @filemtime($path),
                ];
            }
        }

        usort($files, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        // The limit is applied last, so it always leaves out the oldest files.
        return $this->files = array_slice($files, 0, $limit);
    }

    /**
     * Files grouped for the file picker: one group per folder, in folder order.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function grouped(): array
    {
        $groups = [];
        $multipleRoots = count($this->roots()) > 1;

        foreach ($this->all() as $file) {
            $label = $multipleRoots ? $file['root'] : '';
            if ($file['folder'] !== '') {
                $label = ltrim($label . ' / ' . $file['folder'], ' /');
            }
            $groups[$label][] = $file;
        }

        uksort($groups, fn ($a, $b) => $a === '' ? -1 : ($b === '' ? 1 : strnatcasecmp($a, $b)));

        return $groups;
    }

    /**
     * Find a listed file by its id. A plain file name also finds a file in a subfolder when only one has
     * that name, so links and views from 1.0 (which only knew file names) keep working.
     *
     * @return array<string, mixed>|null
     */
    public function find($id): ?array
    {
        if (!is_string($id) || $id === '' || str_contains($id, "\0")) {
            return null;
        }

        $id = str_replace('\\', '/', $id);
        if (in_array('..', explode('/', $id), true)) {
            return null;
        }

        $byName = [];

        foreach ($this->all() as $file) {
            if ($file['id'] === $id) {
                return $file;
            }
            if ($file['name'] === $id) {
                $byName[] = $file;
            }
        }

        return count($byName) === 1 && !str_contains($id, '/') && !str_contains($id, ':') ? $byName[0] : null;
    }

    /**
     * Find a listed file by its full path.
     *
     * @return array<string, mixed>|null
     */
    public function findPath(string $path): ?array
    {
        $path = str_replace('\\', '/', $path);
        foreach ($this->all() as $file) {
            if ($file['path'] === $path) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Forget the cached list, after a file was added or removed.
     */
    public function refresh(): void
    {
        $this->files = null;
    }

    /**
     * Link to a route that takes a file. Ids with a folder go in the query string, because the route's
     * {file} part can't hold a "/".
     *
     * @param array<string, mixed> $query
     */
    public static function route(string $name, string $id, array $query = []): string
    {
        if (!str_contains($id, '/')) {
            return route($name, ['file' => $id] + $query);
        }

        return route($name) . '?' . http_build_query(['file' => $id] + $query);
    }

    /**
     * Relative paths of log files under a folder, going $depth folders deep. Hidden folders are skipped.
     *
     * @return \Generator<int, string>
     */
    private function scan(string $base, string $relative, int $depth): \Generator
    {
        $dir = $relative === '' ? $base : $base . '/' . $relative;
        $items = @scandir($dir);
        if ($items === false) {
            return;
        }

        $folders = [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item[0] === '.') {
                continue;
            }

            $path = $dir . '/' . $item;
            $child = $relative === '' ? $item : $relative . '/' . $item;

            if (is_dir($path)) {
                if ($depth > 0 && !is_link($path)) {
                    $folders[] = $child;
                }
            } elseif (preg_match(self::NAME_PATTERN, $item) && is_readable($path)) {
                yield $child;
            }
        }

        foreach ($folders as $folder) {
            yield from $this->scan($base, $folder, $depth - 1);
        }
    }
}
