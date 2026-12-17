@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Models\AlertRule')
@php
    $channels = collect($rule->channels ?? []);
    $target = fn ($type) => $channels->firstWhere('type', $type)['target'] ?? null;
    $emails = $channels->where('type', 'email')->pluck('target')->implode("\n");
    $field = 'block text-[13px] font-medium mb-1.5';
    $filter = fn ($key) => old('filters.'.$key, ($rule->filters ?? [])[$key] ?? null);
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
                        @foreach (collect(AlertRule::TYPES)->groupBy('group', preserveKeys: true) as $group => $types)
                            <optgroup label="{{ AlertRule::groupLabel($group) }}">
                                @foreach ($types as $key => $definition)<option value="{{ $key }}" @selected(old('type', $rule->type) === $key)>{{ AlertRule::label($key) }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @error('type')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-3" id="threshold-fields">
                    <div>
                        <label for="threshold" class="{{ $field }}">{{ I18n::t('Threshold') }}</label>
                        <input id="threshold" type="number" step="any" min="0" name="threshold" value="{{ old('threshold', $rule->threshold) }}">
                        @error('threshold')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                        <p class="mt-1 text-xs text-faint" data-unit-hint
                           data-count="{{ I18n::t('Number of events in the window') }}" data-ms="{{ I18n::t('Milliseconds (p95 of the window)') }}" data-percent="{{ I18n::t('Percent of requests in the window') }}" data-vital="{{ I18n::t('p75 of the window: ms, or a score for CLS (good: LCP 2500, INP 200, CLS 0.1)') }}"></p>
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

        <x-laracheck::panel :title="I18n::t('Filters')" :sub="I18n::t('narrow down what the rule watches')" body id="filters-panel">
            <div class="grid gap-4 sm:grid-cols-2">
                <div data-filter="platform">
                    <label for="filter-platform" class="{{ $field }}">{{ I18n::t('Platform') }}</label>
                    <select id="filter-platform" name="filters[platform]">
                        <option value="">{{ I18n::t('Backend and frontend') }}</option>
                        <option value="php" @selected($filter('platform') === 'php')>{{ I18n::t('Backend (PHP)') }}</option>
                        <option value="javascript" @selected($filter('platform') === 'javascript')>{{ I18n::t('Frontend (JavaScript)') }}</option>
                    </select>
                    @error('filters.platform')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div data-filter="metric">
                    <label for="filter-metric" class="{{ $field }}">{{ I18n::t('Metric') }}</label>
                    <select id="filter-metric" name="filters[metric]">
                        @foreach (['lcp' => 'LCP (Largest Contentful Paint, ms)', 'inp' => 'INP (Interaction to Next Paint, ms)', 'cls' => 'CLS (Cumulative Layout Shift)', 'fcp' => 'FCP (First Contentful Paint, ms)', 'ttfb' => 'TTFB (Time to First Byte, ms)'] as $key => $label)
                            <option value="{{ $key }}" @selected($filter('metric') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('filters.metric')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div data-filter="level">
                    <label for="filter-level" class="{{ $field }}">{{ I18n::t('Level or worse') }}</label>
                    <select id="filter-level" name="filters[level]">
                        @foreach (\Phpguard\Laracheck\Recorder::LOG_LEVELS as $lvl)<option value="{{ $lvl }}" @selected(($filter('level') ?? 'error') === $lvl)>{{ $lvl }}</option>@endforeach
                    </select>
                </div>
                <div data-filter="message">
                    <label for="filter-message" class="{{ $field }}">{{ I18n::t('Class or message contains') }}</label>
                    <input id="filter-message" type="text" name="filters[message]" value="{{ $filter('message') }}" placeholder="{{ I18n::t('e.g. Payment') }}">
                </div>
                <div data-filter="duration_ms">
                    <label for="filter-duration" class="{{ $field }}">{{ I18n::t('Query slower than (ms)') }}</label>
                    <input id="filter-duration" type="number" step="any" min="0" name="filters[duration_ms]" value="{{ $filter('duration_ms') }}" placeholder="{{ config('laracheck.slow_query_ms', 100) }}">
                    @error('filters.duration_ms')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div data-filter="table">
                    <label for="filter-table" class="{{ $field }}">{{ I18n::t('Table') }}</label>
                    <input id="filter-table" type="text" name="filters[table]" value="{{ $filter('table') }}" placeholder="{{ I18n::t('e.g. orders') }}" class="font-mono">
                    @error('filters.table')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div data-filter="sql">
                    <label for="filter-sql" class="{{ $field }}">{{ I18n::t('SQL contains') }}</label>
                    <input id="filter-sql" type="text" name="filters[sql]" value="{{ $filter('sql') }}" placeholder="{{ I18n::t('e.g. delete from') }}" class="font-mono">
                </div>
                <div data-filter="route">
                    <label for="filter-route" class="{{ $field }}">{{ I18n::t('Route or URL contains') }}</label>
                    <input id="filter-route" type="text" name="filters[route]" value="{{ $filter('route') }}" placeholder="{{ I18n::t('e.g. checkout') }}">
                </div>
                <div data-filter="job">
                    <label for="filter-job" class="{{ $field }}">{{ I18n::t('Job class contains') }}</label>
                    <input id="filter-job" type="text" name="filters[job]" value="{{ $filter('job') }}" placeholder="{{ I18n::t('e.g. SendInvoice') }}">
                </div>
                <div data-filter="task">
                    <label for="filter-task" class="{{ $field }}">{{ I18n::t('Task contains') }}</label>
                    <input id="filter-task" type="text" name="filters[task]" value="{{ $filter('task') }}" placeholder="{{ I18n::t('e.g. backup:run') }}">
                </div>
                <div data-filter="host">
                    <label for="filter-host" class="{{ $field }}">{{ I18n::t('Host or URL contains') }}</label>
                    <input id="filter-host" type="text" name="filters[host]" value="{{ $filter('host') }}" placeholder="{{ I18n::t('e.g. api.stripe.com') }}">
                </div>
                <div data-filter="name">
                    <label for="filter-name" class="{{ $field }}">{{ I18n::t('Mail or notification class contains') }}</label>
                    <input id="filter-name" type="text" name="filters[name]" value="{{ $filter('name') }}" placeholder="{{ I18n::t('e.g. InvoiceMail') }}">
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
            const types = @json(AlertRule::TYPES);
            const type = document.getElementById('type');
            const threshold = document.getElementById('threshold-fields');
            const hint = document.querySelector('[data-unit-hint]');
            const panel = document.getElementById('filters-panel');
            const sync = () => {
                const definition = types[type.value] || { filters: [] };
                threshold.hidden = definition.kind !== 'threshold';
                hint.textContent = hint.dataset[definition.unit || 'count'] || '';
                document.querySelectorAll('[data-filter]').forEach((el) => {
                    const on = definition.filters.includes(el.dataset.filter);
                    el.hidden = !on;
                    el.querySelectorAll('input, select').forEach((input) => {
                        input.disabled = !on; // hidden filters are not sent
                        input.required = on && (definition.required || []).includes(el.dataset.filter);
                    });
                });
                panel.hidden = definition.filters.length === 0;
            };
            type.addEventListener('change', sync);
            sync();
        })();
    </script>
</x-laracheck::layouts.app>
