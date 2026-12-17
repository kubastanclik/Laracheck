@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :title="I18n::t('Installation')" :bare="true">
    <x-laracheck::panel class="max-w-2xl" body>
        <h2 class="text-base font-semibold tracking-tight">{{ I18n::t('The laracheck tables are missing or out of date') }}</h2>
        <p class="mt-2 max-w-prose text-muted">
            {{ I18n::t('laracheck stores its data in your app\'s database (connection :connection), in tables prefixed with laracheck_. Create or update them with one click, or from the console:', ['connection' => config('laracheck.connection') ?: config('database.default')]) }}
        </p>
        <pre class="block-code mt-4">php artisan laracheck:install</pre>
        <form method="POST" action="{{ route('laracheck.install') }}" class="mt-5">
            @csrf
            <button class="btn btn-primary" type="submit">{{ I18n::t('Create tables') }}</button>
        </form>
    </x-laracheck::panel>
</x-laracheck::layouts.app>
