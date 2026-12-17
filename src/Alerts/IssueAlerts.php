<?php

namespace Phpguard\Laracheck\Alerts;

use Illuminate\Support\Str;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Models\Issue;
use Phpguard\Laracheck\Support\I18n;

/** "New issue" and "regression" rules fire right when the exception is stored. */
class IssueAlerts
{
    public function __construct(private AlertDispatcher $dispatcher) {}

    public function issueOccurred(Issue $issue, bool $isNew, bool $isRegression): void
    {
        $type = match (true) {
            $isNew => 'new_issue',
            $isRegression => 'regression',
            default => null,
        };

        if ($type === null) {
            return;
        }

        $rules = AlertRule::where('type', $type)->where('enabled', true)->get()
            ->filter(fn (AlertRule $rule) => $rule->matchesIssue($issue));
        if ($rules->isEmpty()) {
            return;
        }

        $replace = ['app' => config('app.name'), 'class' => $issue->exception_class];
        $subject = $type === 'new_issue' ? I18n::t('New issue in :app: :class', $replace) : I18n::t('Regression in :app: :class', $replace);
        $body = Str::limit($issue->message, 500)."\n"
            .($issue->file ? "{$issue->file}:{$issue->line}\n" : '')
            .I18n::t('Environment: :env, release: :release', ['env' => $issue->environment ?? '-', 'release' => $issue->last_release ?? '-']);

        foreach ($rules as $rule) {
            $this->dispatcher->send($rule, $subject, $body, route('laracheck.issues.show', $issue));
        }
    }
}
