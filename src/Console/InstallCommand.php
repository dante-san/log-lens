<?php

namespace Laxmidhar\LogLens\Console;

use Illuminate\Console\Command;
use Laxmidhar\LogLens\LogLens;

class InstallCommand extends Command
{
    protected $signature = 'loglens:install {--force : Overwrite config/loglens.php if it is already there}';

    protected $description = 'Set up Log Lens: copy the settings file and show how to limit who can open the page';

    public function handle(): int
    {
        $this->components->info('Setting up Log Lens ' . LogLens::VERSION);

        $this->callSilently('vendor:publish', array_filter([
            '--tag' => 'loglens-config',
            '--force' => $this->option('force') ?: null,
        ]));

        $this->components->twoColumnDetail('Settings file', file_exists(config_path('loglens.php')) ? '<fg=green>config/loglens.php</>' : '<fg=red>not copied</>');

        $prefix = trim((string) config('loglens.route_prefix', 'logs'), '/');
        $this->components->twoColumnDetail('Page address', url($prefix));
        $this->components->twoColumnDetail(
            'Who can open it',
            LogLens::isProtected() ? '<fg=green>limited by your login check</>' : '<fg=yellow>anyone who has the link</>'
        );

        if (!LogLens::isProtected()) {
            $this->newLine();
            $this->components->warn('Log files often hold private data. Before using Log Lens on a live site, pick one:');
            $this->line('  1. In config/loglens.php:  <comment>\'middleware\' => [\'web\', \'auth\'],</comment>');
            $this->line('  2. A gate:                 <comment>\'gate\' => \'viewLogLens\',</comment> and Gate::define(\'viewLogLens\', fn ($user) => $user->is_admin);');
            $this->line('  3. A callback in AppServiceProvider::boot():');
            $this->line('     <comment>\Laxmidhar\LogLens\LogLens::auth(fn ($request) => $request->user()?->is_admin);</comment>');
            $this->newLine();
            $this->line('  More: https://github.com/dante-san/log-lens#security');
        }

        $this->newLine();
        $this->components->info('Done. Open ' . url($prefix) . ' to see your logs.');

        return self::SUCCESS;
    }
}
