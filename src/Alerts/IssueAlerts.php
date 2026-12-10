<?php

namespace Phpguard\Laracheck\Alerts;

use Illuminate\Support\Str;
use Phpguard\Laracheck\Models\AlertRule;
use Phpguard\Laracheck\Models\Issue;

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

        $rules = AlertRule::where('type', $type)->where('enabled', true)->get();
        if ($rules->isEmpty()) {
            return;
        }

        $label = $type === 'new_issue' ? 'Nowy błąd' : 'Regresja';
        $subject = $label.' w '.config('app.name').": {$issue->exception_class}";
        $body = Str::limit($issue->message, 500)."\n"
            .($issue->file ? "{$issue->file}:{$issue->line}\n" : '')
            .'Środowisko: '.($issue->environment ?? '-').', release: '.($issue->last_release ?? '-');

        foreach ($rules as $rule) {
            $this->dispatcher->send($rule, $subject, $body, route('laracheck.issues.show', $issue));
        }
    }
}
