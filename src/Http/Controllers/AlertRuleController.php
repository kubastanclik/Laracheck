<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Phpguard\Laracheck\Alerts\AlertDispatcher;
use Phpguard\Laracheck\Models\AlertNotification;
use Phpguard\Laracheck\Models\AlertRule;

class AlertRuleController extends Controller
{
    public function index(): View
    {
        return view('laracheck::alerts.index', [
            'rules' => AlertRule::orderBy('name')->get(),
            'history' => AlertNotification::with('rule')->latest('created_at')->limit(30)->get(),
        ]);
    }

    public function create(): View
    {
        return view('laracheck::alerts.form', ['rule' => new AlertRule([
            'type' => 'new_issue', 'window_minutes' => 5, 'cooldown_minutes' => 30, 'enabled' => true, 'channels' => [],
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        AlertRule::create($this->validated($request));

        return redirect()->route('laracheck.alerts.index')->with('status', 'Reguła alertu utworzona.');
    }

    public function edit(AlertRule $alert): View
    {

        return view('laracheck::alerts.form', ['rule' => $alert]);
    }

    public function update(Request $request, AlertRule $alert): RedirectResponse
    {
        $alert->update($this->validated($request));

        return redirect()->route('laracheck.alerts.index')->with('status', 'Reguła zapisana.');
    }

    public function destroy(AlertRule $alert): RedirectResponse
    {
        $alert->delete();

        return redirect()->route('laracheck.alerts.index')->with('status', 'Reguła usunięta.');
    }

    public function test(AlertRule $alert, AlertDispatcher $dispatcher): RedirectResponse
    {
        $dispatcher->send($alert, "Test alertu: {$alert->name}", 'To jest testowe powiadomienie z laracheck. Jeśli je widzisz, kanał działa.', route('laracheck.alerts.index'));

        return back()->with('status', 'Wysłano testowe powiadomienie.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'type' => ['required', Rule::in(array_keys(AlertRule::LABELS))],
            'threshold' => [Rule::requiredIf(in_array($request->input('type'), AlertRule::THRESHOLD_TYPES, true)), 'nullable', 'numeric', 'min:0'],
            'window_minutes' => 'nullable|integer|min:1|max:1440',
            'cooldown_minutes' => 'nullable|integer|min:0|max:10080',
            'emails' => ['nullable', 'string', 'max:2000', function (string $attribute, mixed $value, \Closure $fail) {
                $invalid = array_filter(self::splitEmails($value), fn ($e) => Validator::make(['e' => $e], ['e' => 'email'])->fails());
                if ($invalid) {
                    $fail('Nieprawidłowe adresy: '.implode(', ', $invalid));
                }
            }],
            'slack_webhook' => 'nullable|url:https|max:500',
            'discord_webhook' => 'nullable|url:https|max:500',
            'webhook_url' => 'nullable|url:http,https|max:500',
        ]);

        $channels = array_map(fn ($e) => ['type' => 'email', 'target' => $e], self::splitEmails($data['emails'] ?? ''));
        foreach (['slack' => 'slack_webhook', 'discord' => 'discord_webhook', 'webhook' => 'webhook_url'] as $type => $field) {
            if (! empty($data[$field])) {
                $channels[] = ['type' => $type, 'target' => $data[$field]];
            }
        }

        if ($channels === []) {
            throw ValidationException::withMessages(['emails' => 'Podaj co najmniej jeden kanał powiadomień.']);
        }

        return [
            'name' => $data['name'],
            'type' => $data['type'],
            'threshold' => in_array($data['type'], AlertRule::THRESHOLD_TYPES, true) ? $data['threshold'] : null,
            'window_minutes' => $data['window_minutes'] ?? 5,
            'cooldown_minutes' => $data['cooldown_minutes'] ?? 30,
            'enabled' => $request->boolean('enabled', true),
            'channels' => $channels,
        ];
    }

    private static function splitEmails(mixed $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $value))));
    }
}
