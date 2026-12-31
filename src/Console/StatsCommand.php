<?php

namespace Laxmidhar\LogLens\Console;

use Illuminate\Console\Command;
use Laxmidhar\LogLens\Services\LogFiles;
use Laxmidhar\LogLens\Services\LogParser;

class StatsCommand extends Command
{
    protected $signature = 'loglens:stats
        {file? : The file to count, as shown in Log Lens. The newest file when left out}';

    protected $description = 'Show how many entries of each level a log file has';

    public function handle(LogFiles $files, LogParser $parser): int
    {
        $asked = $this->argument('file');
        $file = $asked === null ? ($files->all()[0] ?? null) : $files->find((string) $asked);

        if ($file === null && $asked === null) {
            $this->components->info('There are no log files yet.');

            return self::SUCCESS;
        }

        if ($file === null) {
            $this->components->error('No log file called "' . $asked . '". Pick one of:');
            foreach ($files->all() as $listed) {
                $this->line('  ' . $listed['id']);
            }

            return self::FAILURE;
        }

        $stats = $parser->stats($file['path']);

        $this->components->info($file['id']);
        foreach (LogParser::LEVELS as $level) {
            $this->components->twoColumnDetail(ucfirst($level), number_format($stats[$level] ?? 0));
        }
        $this->components->twoColumnDetail('All', number_format(array_sum($stats)));

        return self::SUCCESS;
    }
}
