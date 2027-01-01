<?php

namespace Laxmidhar\LogLens\Services;

/**
 * Where Log Lens keeps its saved counts: one small file per log file and filter, in
 * storage/framework/cache/loglens by default (config "index_path").
 *
 * Writes go to a temporary file that is then renamed, so a reader never sees half a file.
 * A lock file per index stops two requests from building the same index at once.
 */
class IndexStore
{
    private const KEEP_DAYS = 14;
    private const KEEP_FILES = 400;

    public function path(): string
    {
        $path = config('loglens.index_path');

        return rtrim(is_string($path) && $path !== '' ? $path : storage_path('framework/cache/loglens'), '/\\');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function load(string $key): ?array
    {
        $file = $this->file($key);
        if (!is_file($file)) {
            return null;
        }

        $data = @file_get_contents($file);
        if ($data === false || $data === '') {
            return null;
        }

        $state = @unserialize($data, ['allowed_classes' => false]);

        return is_array($state) ? $state : null;
    }

    /**
     * @param array<string, mixed> $state
     */
    public function save(string $key, array $state): void
    {
        $dir = $this->path();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return; // Not writable: Log Lens still works, it just counts again next time.
        }

        $file = $this->file($key);
        $temp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temp, serialize($state)) === false) {
            return;
        }
        if (!@rename($temp, $file)) {
            @unlink($temp);
        }

        if (random_int(1, 50) === 1) {
            $this->prune();
        }
    }

    /**
     * Take the lock for one index. With $wait false, gives up at once (null) when another request holds it.
     *
     * @return resource|null|false false when locking is not possible here (the caller goes on without it)
     */
    public function lock(string $key, bool $wait)
    {
        $dir = $this->path();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }

        $handle = @fopen($this->file($key) . '.lock', 'c');
        if (!$handle) {
            return false;
        }

        if (!flock($handle, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }

    /**
     * @param resource|false $handle
     */
    public function unlock($handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * Remove every saved index, for example after changing the log formats.
     */
    public function flush(): int
    {
        $removed = 0;
        foreach (glob($this->path() . '/*.idx*') ?: [] as $file) {
            if (@unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Remove one saved index.
     */
    public function forget(string $key): void
    {
        $file = $this->file($key);
        foreach ([$file, $file . '.lock'] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function file(string $key): string
    {
        return $this->path() . '/' . $key . '.idx';
    }

    /**
     * Searches leave an index behind each. Drop old ones and keep the folder small.
     */
    private function prune(): void
    {
        $files = glob($this->path() . '/*.idx') ?: [];
        $times = [];
        foreach ($files as $file) {
            $times[$file] = (int) @filemtime($file);
        }
        arsort($times);

        $cutoff = time() - self::KEEP_DAYS * 86400;
        $i = 0;
        foreach ($times as $file => $time) {
            if (++$i > self::KEEP_FILES || $time < $cutoff) {
                @unlink($file);
                @unlink($file . '.lock');
            }
        }

        // Left behind when a request was cut off halfway.
        foreach (array_merge(glob($this->path() . '/*.tmp') ?: [], glob($this->path() . '/*.lock') ?: []) as $file) {
            if ((int) @filemtime($file) < $cutoff && !is_file(substr($file, 0, -5))) {
                @unlink($file);
            }
        }
    }
}
