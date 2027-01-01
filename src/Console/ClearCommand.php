<?php

namespace Laxmidhar\LogLens\Console;

use Illuminate\Console\Command;
use Laxmidhar\LogLens\Services\LogFiles;
use Laxmidhar\LogLens\Services\LogParser;

class ClearCommand extends Command
{
    protected $signature = 'loglens:clear
        {file? : The file to empty, as shown in Log Lens, for example laravel.log}
        {--all : Empty every log file Log Lens shows}
        {--force : Do not ask first}';

    protected $description = 'Empty one log file, or all of them';

    public function handle(LogFiles $files, LogParser $parser): int
    {
        if ($this->option('all')) {
            $targets = $files->all();
        } else {
            $found = $files->find((string) ($this->argument('file') ?? 'laravel.log'));
            if ($found === null) {
                $this->components->error('No log file called "' . ($this->argument('file') ?? 'laravel.log') . '". Run with --all, or pick one of:');
                foreach ($files->all() as $file) {
                    $this->line('  ' . $file['id']);
                }

                return self::FAILURE;
            }
            $targets = [$found];
        }

        if ($targets === []) {
            $this->components->info('There are no log files to empty.');

            return self::SUCCESS;
        }

        $question = count($targets) === 1
            ? 'Empty ' . $targets[0]['id'] . '? This can\'t be undone.'
            : 'Empty all ' . count($targets) . ' log files? This can\'t be undone.';

        if (!$this->option('force') && !$this->confirm($question)) {
            $this->components->info('Nothing was changed.');

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($targets as $file) {
            $ok = @file_put_contents($file['path'], '') !== false;
            if ($ok) {
                $parser->forget($file['path']);
            } else {
                $failed = true;
            }
            $this->components->twoColumnDetail($file['id'], $ok ? '<fg=green>emptied</>' : '<fg=red>could not be written</>');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
