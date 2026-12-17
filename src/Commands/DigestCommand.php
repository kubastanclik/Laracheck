<?php

namespace Phpguard\Laracheck\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Phpguard\Laracheck\Digest\Digest;
use Phpguard\Laracheck\Mail\DigestMail;

class DigestCommand extends Command
{
    protected $signature = 'laracheck:digest {--to=* : Recipients (default: LARACHECK_DIGEST_EMAILS)} {--days=7 : Length of the period}';

    protected $description = 'E-mail a summary of the last week: errors, regressions, slow endpoints, failed jobs, compared with the week before';

    public function handle(Digest $digest): int
    {
        $to = array_values(array_filter($this->option('to') ?: (array) config('laracheck.digest.emails', [])));
        if ($to === []) {
            $this->error('No recipients: set LARACHECK_DIGEST_EMAILS or pass --to=you@example.com');

            return self::FAILURE;
        }

        Mail::to($to)->send(new DigestMail($digest->build(max(1, (int) $this->option('days')))));
        $this->components->info('Digest sent to '.implode(', ', $to).'.');

        return self::SUCCESS;
    }
}
