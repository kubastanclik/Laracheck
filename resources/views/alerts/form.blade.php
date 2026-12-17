@use('Phpguard\Laracheck\Support\I18n')
@php
    $channels = collect($rule->channels ?? []);
    $target = fn ($type) => $channels->firstWhere('type', $type)['target'] ?? null;
    $emails = $channels->where('type', 'email')->pluck('target')->implode("\n");
    $field = 'block text-[13px] font-medium mb-1.5';
@endphp
<x-laracheck::layouts.app :title="$rule->exists ? I18n::t('Edit rule') : I18n::t('New alert rule')" :crumbs="I18n::t('Alerts')">
    <form method="POST" action="{{ $rule->exists ? route('laracheck.alerts.update', [$rule]) : route('laracheck.alerts.store') }}" class="max-w-3xl space-y-5">
        @csrf @if ($rule->exists) @method('PUT') @endif
        <x-laracheck::panel :title="I18n::t('Condition')" body>
            <div class="space-y-4">
                <div>
                    <label for="name" class="{{ $field }}">{{ I18n::t('Name') }}</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $rule->name) }}" required placeholder="{{ I18n::t('e.g. Production errors') }}">
                    @error('name')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="type" class="{{ $field }}">{{ I18n::t('Notify when') }}</label>
                    <select id="type" name="type">
                        @foreach (array_keys(\Phpguard\Laracheck\Models\AlertRule::LABELS) as $key)<option value="{{ $key }}" @selected(old('type', $rule->type) === $key)>{{ \Phpguard\Laracheck\Models\AlertRule::label($key) }}</option>@endforeach
                    </select>
                </div>
                <div class="grid gap-4 sm:grid-cols-3" id="threshold-fields">
                    <div>
                        <label for="threshold" class="{{ $field }}">{{ I18n::t('Threshold') }}</label>
                        <input id="threshold" type="number" step="any" min="0" name="threshold" value="{{ old('threshold', $rule->threshold) }}">
                        @error('threshold')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-faint">{{ I18n::t('Number of events, or ms for p95') }}</p>
                    </div>
                    <div>
                        <label for="window_minutes" class="{{ $field }}">{{ I18n::t('Window (min)') }}</label>
                        <input id="window_minutes" type="number" min="1" name="window_minutes" value="{{ old('window_minutes', $rule->window_minutes) }}">
                    </div>
                    <div>
                        <label for="cooldown_minutes" class="{{ $field }}">{{ I18n::t('Pause after an alert (min)') }}</label>
                        <input id="cooldown_minutes" type="number" min="0" name="cooldown_minutes" value="{{ old('cooldown_minutes', $rule->cooldown_minutes) }}">
                    </div>
                </div>
            </div>
        </x-laracheck::panel>

        <x-laracheck::panel :title="I18n::t('Notification channels')" :sub="I18n::t('fill in at least one')" body>
            <div class="space-y-4">
                <div>
                    <label for="emails" class="{{ $field }}">{{ I18n::t('E-mail addresses') }}</label>
                    <textarea id="emails" name="emails" placeholder="{{ I18n::t('one address per line') }}">{{ old('emails', $emails) }}</textarea>
                    @error('emails')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="slack_webhook" class="{{ $field }}">Slack: Incoming Webhook URL</label>
                    <input id="slack_webhook" type="url" name="slack_webhook" value="{{ old('slack_webhook', $target('slack')) }}" placeholder="https://hooks.slack.com/services/…">
                    @error('slack_webhook')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="discord_webhook" class="{{ $field }}">Discord: Webhook URL</label>
                    <input id="discord_webhook" type="url" name="discord_webhook" value="{{ old('discord_webhook', $target('discord')) }}" placeholder="https://discord.com/api/webhooks/…">
                    @error('discord_webhook')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="webhook_url" class="{{ $field }}">{{ I18n::t('Custom webhook (POST JSON)') }}</label>
                    <input id="webhook_url" type="url" name="webhook_url" value="{{ old('webhook_url', $target('webhook')) }}" placeholder="https://…">
                    @error('webhook_url')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-laracheck::panel>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <label class="inline-flex items-center gap-2 text-[13.5px]">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $rule->enabled ?? true))> {{ I18n::t('Rule enabled') }}
            </label>
            <div class="flex gap-2"><a href="{{ route('laracheck.alerts.index') }}" class="btn">{{ I18n::t('Cancel') }}</a><button class="btn btn-primary" type="submit">{{ I18n::t('Save rule') }}</button></div>
        </div>
    </form>
    <script>
        (() => {
            const type = document.getElementById('type');
            const fields = document.getElementById('threshold-fields');
            const eventTypes = @json(\Phpguard\Laracheck\Models\AlertRule::EVENT_TYPES);
            const sync = () => { fields.hidden = eventTypes.includes(type.value); };
            type.addEventListener('change', sync); sync();
        })();
    </script>
</x-laracheck::layouts.app>
