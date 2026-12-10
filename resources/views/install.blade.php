<x-laracheck::layouts.app title="Instalacja" :bare="true">
    <div class="card">
        <div class="card-head"><h2>Brakuje tabel laracheck</h2></div>
        <div class="card-body">
            <p>laracheck zapisuje dane w bazie Twojej aplikacji (połączenie <span class="mono">{{ config('laracheck.connection') ?: config('database.default') }}</span>),
                w tabelach z prefiksem <span class="mono">laracheck_</span>. Utwórz je jednym kliknięciem albo z konsoli:</p>
            <pre class="block">php artisan laracheck:install</pre>
            <form method="POST" action="{{ route('laracheck.install') }}" style="margin-top:14px">
                @csrf
                <button class="btn primary" type="submit">Utwórz tabele</button>
            </form>
        </div>
    </div>
</x-laracheck::layouts.app>
