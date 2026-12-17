<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Phpguard\Laracheck\Updates\UpdateChecker;

/**
 * Updates laracheck in this app: composer update, then the new version's migrations, then a check.
 * Steps after composer run in fresh processes so they use the new code.
 */
class UpdateCommand extends Command
{
    protected $signature = 'laracheck:update
        {--force : Do not ask for confirmation}
        {--composer= : Path to the composer binary (default: composer)}';

    protected $description = 'Update the laracheck package, run its new migrations and check that it works';

    public function handle(UpdateChecker $updates): int
    {
        $before = $updates->current();
        $status = $updates->status(refresh: true);

        $this->components->info("laracheck {$before}".($status['latest'] ?? null ? ", latest release: {$status['latest']}" : ''));
        foreach (array_reverse($status['newer'] ?? []) as $release) {
            $this->line("  <options=bold>{$release['version']}</>".($release['security'] ? ' <fg=red>security</>' : ''));
            foreach (array_slice(array_filter(array_map('trim', explode("\n", $release['notes']))), 0, 8) as $line) {
                $this->line('    '.$line);
            }
        }

        if (! $this->option('force') && ! $this->confirm('Update now?', true)) {
            return self::SUCCESS;
        }

        $php = PHP_BINARY;
        $composer = $this->option('composer') ?: config('laracheck.updates.composer', 'composer');
        $steps = [
            'Updating the package' => [$composer, 'update', UpdateChecker::PACKAGE, '--with-dependencies', '--no-interaction'],
            'Running new migrations' => [$php, 'artisan', 'laracheck:install', '--no-interaction'],
            'Clearing compiled views' => [$php, 'artisan', 'view:clear'],
            'Checking that it works' => [$php, 'artisan', 'laracheck:test'],
        ];

        foreach ($steps as $label => $command) {
            $result = null;
            $this->components->task($label, function () use ($command, &$result) {
                $result = Process::path(base_path())->timeout(600)->run($command);

                return $result->successful();
            });

            if (! $result->successful()) {
                $this->newLine();
                $this->error(trim($result->errorOutput() ?: $result->output()));

                return self::FAILURE;
            }
        }

        $this->components->info('Done. Open '.route('laracheck.overview'));

        return self::SUCCESS;
    }
}
