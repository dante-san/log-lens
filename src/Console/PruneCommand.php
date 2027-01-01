<?php

namespace Laxmidhar\LogLens\Console;

use Illuminate\Console\Command;
use Laxmidhar\LogLens\Services\LogFiles;
use Laxmidhar\LogLens\Services\LogParser;

class PruneCommand extends Command
{
    protected $signature = 'loglens:prune
        {--days=30 : Delete log files that have not changed for this many days}
        {--all-folders : Also look in the other folders from the "paths" setting, not only the first one}
        {--dry-run : Only list the files, delete nothing}
        {--force : Do not ask first}';

    protected $description = 'Delete old log files';

    public function handle(LogFiles $files, LogParser $parser): int
    {
        $days = (string) $this->option('days');
        if (!ctype_digit($days) || (int) $days < 1) {
            $this->components->error('--days must be a whole number, 1 or more.');

            return self::FAILURE;
        }

        $before = now()->subDays((int) $days)->getTimestamp();
        $old = array_values(array_filter($this->candidates($files), fn (array $file) => $file['modified'] < $before));

        if ($old === []) {
            $this->components->info("No log files are older than {$days} days.");

            return self::SUCCESS;
        }

        foreach ($old as $file) {
            $this->components->twoColumnDetail($file['id'], 'last changed ' . date('Y-m-d', $file['modified']));
        }

        $what = count($old) === 1 ? 'this file' : 'these ' . count($old) . ' files';
        if ($this->option('dry-run')) {
            $this->components->info("Nothing was deleted. Without --dry-run, {$what} would be deleted.");

            return self::SUCCESS;
        }

        if (!$this->option('force') && !$this->confirm("Delete {$what}? This can't be undone.")) {
            $this->components->info('Nothing was changed.');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($old as $file) {
            // The question may have been open for a while: leave a file alone when it was written to since.
            clearstatcache(true, $file['path']);
            if (is_file($file['path']) && (int) filemtime($file['path']) >= $before) {
                $this->components->warn($file['id'] . ' was changed just now, so it was kept.');
                continue;
            }
            $parser->forget($file['path']);
            if (is_file($file['path']) && !@unlink($file['path'])) {
                $this->components->error($file['id'] . ' could not be deleted.');
                $failed++;
            }
        }

        if ($failed > 0) {
            return self::FAILURE;
        }

        $this->components->info('Done.');

        return self::SUCCESS;
    }

    /**
     * Files in the first folder, or in every folder with --all-folders. Other folders can hold logs of the
     * whole server, such as /var/log/nginx, so they are left alone unless asked for.
     *
     * @return array<int, array<string, mixed>>
     */
    private function candidates(LogFiles $files): array
    {
        // The page lists a limited number of files; old files past that limit count here too.
        $limit = config('loglens.max_files');
        config(['loglens.max_files' => PHP_INT_MAX]);
        try {
            $all = $files->all();
        } finally {
            config(['loglens.max_files' => $limit]);
        }

        if ($this->option('all-folders')) {
            return $all;
        }

        $first = $files->uploadPath() . '/';

        return array_filter($all, fn (array $file) => str_starts_with($file['path'], $first));
    }
}
