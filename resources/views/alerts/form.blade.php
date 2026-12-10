@php
    $channels = collect($rule->channels ?? []);
    $target = fn ($type) => $channels->firstWhere('type', $type)['target'] ?? null;
    $emails = $channels->where('type', 'email')->pluck('target')->implode("\n");
@endphp
<x-laracheck::layouts.app :title="$rule->exists ? 'Edytuj regułę' : 'Nowa reguła alertu'" crumbs="Alerty">
    <div class="card" style="max-width:720px">
        <div class="card-body">
            <form method="POST" action="{{ $rule->exists ? route('laracheck.alerts.update', [$rule]) : route('laracheck.alerts.store') }}">
                @csrf @if ($rule->exists) @method('PUT') @endif
                <div class="field"><label for="name">Nazwa</label><input id="name" type="text" name="name" value="{{ old('name', $rule->name) }}" required>@error('name')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="field">
                    <label for="type">Warunek</label>
                    <select id="type" name="type">
                        @foreach (\Phpguard\Laracheck\Models\AlertRule::LABELS as $key => $label)<option value="{{ $key }}" @selected(old('type', $rule->type) === $key)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-3" id="threshold-fields">
                    <div class="field"><label for="threshold">Próg</label><input id="threshold" type="number" step="any" min="0" name="threshold" value="{{ old('threshold', $rule->threshold) }}">@error('threshold')<div class="error">{{ $message }}</div>@enderror<div class="hint">Liczba zdarzeń albo ms dla p95</div></div>
                    <div class="field"><label for="window_minutes">Okno (min)</label><input id="window_minutes" type="number" min="1" name="window_minutes" value="{{ old('window_minutes', $rule->window_minutes) }}"></div>
                    <div class="field"><label for="cooldown_minutes">Przerwa po alercie (min)</label><input id="cooldown_minutes" type="number" min="0" name="cooldown_minutes" value="{{ old('cooldown_minutes', $rule->cooldown_minutes) }}"></div>
                </div>
                <h3 style="margin:8px 0 12px">Kanały powiadomień</h3>
                <div class="field"><label for="emails">Adresy e-mail</label><textarea id="emails" name="emails" placeholder="jeden adres w linii">{{ old('emails', $emails) }}</textarea>@error('emails')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="field"><label for="slack_webhook">Slack – Incoming Webhook URL</label><input id="slack_webhook" type="url" name="slack_webhook" value="{{ old('slack_webhook', $target('slack')) }}" placeholder="https://hooks.slack.com/services/…">@error('slack_webhook')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="field"><label for="discord_webhook">Discord – Webhook URL</label><input id="discord_webhook" type="url" name="discord_webhook" value="{{ old('discord_webhook', $target('discord')) }}">@error('discord_webhook')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="field"><label for="webhook_url">Własny webhook (POST JSON)</label><input id="webhook_url" type="url" name="webhook_url" value="{{ old('webhook_url', $target('webhook')) }}">@error('webhook_url')<div class="error">{{ $message }}</div>@enderror</div>
                <div class="field">
                    <input type="hidden" name="enabled" value="0">
                    <label style="font-weight:400"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $rule->enabled ?? true))> Reguła aktywna</label>
                </div>
                <div class="row"><button class="btn primary" type="submit">Zapisz</button><a href="{{ route('laracheck.alerts.index') }}" class="btn">Anuluj</a></div>
            </form>
        </div>
    </div>
    <script>
        (() => {
            const type = document.getElementById('type');
            const fields = document.getElementById('threshold-fields');
            const eventTypes = @json(\Phpguard\Laracheck\Models\AlertRule::EVENT_TYPES);
            const sync = () => { fields.style.display = eventTypes.includes(type.value) ? 'none' : ''; };
            type.addEventListener('change', sync); sync();
        })();
    </script>
</x-laracheck::layouts.app>
