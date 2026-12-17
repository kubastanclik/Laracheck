<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Phpguard\Laracheck\Releases\Deploys;

class DeployCommand extends Command
{
    protected $signature = 'laracheck:deploy
        {release? : Version or commit (default: LARACHECK_RELEASE, then the current git commit)}
        {--url= : Link to the release or pull request}
        {--notes= : What changed}';

    protected $description = 'Mark a deploy, so laracheck can compare errors and response times before and after it';

    public function handle(): int
    {
        $release = $this->argument('release') ?: config('laracheck.release') ?: $this->gitCommit();
        if (! $release) {
            $this->error('No release given, LARACHECK_RELEASE is empty and this is not a git checkout.');

            return self::FAILURE;
        }

        Deploys::record($release, config('laracheck.environment'), $this->option('url'), $this->option('notes'));
        $this->components->info("Deploy of {$release} recorded.");

        return self::SUCCESS;
    }

    private function gitCommit(): ?string
    {
        $result = Process::path(base_path())->run(['git', 'rev-parse', '--short', 'HEAD']);

        return $result->successful() ? trim($result->output()) ?: null : null;
    }
}
