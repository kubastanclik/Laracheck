<x-laracheck::layouts.app title="Instalacja" :bare="true">
    <x-laracheck::panel class="max-w-2xl" body>
        <h2 class="text-base font-semibold tracking-tight">Brakuje tabel laracheck</h2>
        <p class="mt-2 max-w-prose text-muted">
            laracheck zapisuje dane w bazie Twojej aplikacji (połączenie <span class="mono text-ink">{{ config('laracheck.connection') ?: config('database.default') }}</span>),
            w tabelach z prefiksem <span class="mono text-ink">laracheck_</span>. Utwórz je jednym kliknięciem albo z konsoli:
        </p>
        <pre class="block-code mt-4">php artisan laracheck:install</pre>
        <form method="POST" action="{{ route('laracheck.install') }}" class="mt-5">
            @csrf
            <button class="btn btn-primary" type="submit">Utwórz tabele</button>
        </form>
    </x-laracheck::panel>
</x-laracheck::layouts.app>
