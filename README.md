# laracheck

Monitoring błędów i wydajności, który instaluje się **w Twojej aplikacji Laravel**. Pokrywa to, co dają Sentry i Laravel Nightwatch, ale bez osobnego serwera, kont i kluczy API. Panel działa pod adresem `https://twoja-aplikacja.pl/laracheck`, a dane trafiają do bazy, której aplikacja już używa.

## Instalacja

```bash
composer require phpguard/laracheck
php artisan laracheck:install     # tworzy tabele laracheck_* i pokazuje adres panelu
```

Dopóki paczki nie ma na Packagist, najpierw dodaj repozytorium do `composer.json` aplikacji:

```bash
composer config repositories.laracheck vcs https://github.com/kubastanclik/Laracheck.git
composer require phpguard/laracheck:dev-main
```

Na tym koniec. Lokalnie (`APP_ENV=local`) panel jest od razu otwarty. Jeśli pominiesz `laracheck:install`, panel sam zaproponuje utworzenie tabel przyciskiem.

**Dostęp na produkcji:** wybierz jeden ze sposobów.

```dotenv
# .env: zalogowani użytkownicy z tymi adresami
LARACHECK_ALLOWED_EMAILS=ty@firma.pl,kolega@firma.pl
```

```php
// albo AppServiceProvider::boot()
Gate::define('viewLaracheck', fn ($user) => $user->is_admin);
```

Niezalogowany użytkownik trafia na stronę logowania aplikacji (jeśli istnieje trasa `login`). Pozostali dostają 403.

**Scheduler:** laracheck dopisuje do schedulera aplikacji dwa zadania: `laracheck:alerts` (co minutę) i `laracheck:prune` (codziennie). Działają, jeśli na serwerze jest standardowy cron `* * * * * php artisan schedule:run`. Bez crona nadal działają alerty o nowych błędach i regresjach, bo są wysyłane od razu.

Sprawdzenie działania: `php artisan laracheck:test` zapisuje testowy wyjątek.

**Aktualizacja paczki:** panel sam informuje o nowej wersji (lista zmian w Settings → Updates). Aktualizacja jedną komendą: `php artisan laracheck:update` (composer update paczki, nowe migracje, test). Przy wdrożeniu przez `composer install` uruchom potem `php artisan migrate`, a jeśli zapomnisz, panel sam wykryje brakujące migracje.

## Co zbiera

| Obszar | Co widać w panelu |
|---|---|
| **Błędy** (jak Sentry) | Wyjątki PHP i błędy JavaScript z przeglądarek użytkowników. Stack trace z kodem źródłowym z kolorowaniem składni, w którym ramki frameworka są zwinięte, a każda ramka otwiera plik w edytorze (PhpStorm, VS Code, Cursor…). Błędy JS przechodzą przez **source mapy**, więc widać oryginalny plik, funkcję i kod. Te same błędy grupują się w jeden wpis. |
| **Praca z błędami** | Statusy (nierozwiązany, rozwiązany, „rozwiąż w następnym wydaniu”, ignorowany na 1 h, 24 h, 7 dni albo do N kolejnych wystąpień) z wykrywaniem regresji. Przypisanie osoby, komentarze z historią zmian, link do zgłoszenia i przycisk „Create GitHub issue” z wypełnionym opisem. |
| **Wydania i deploye** | `php artisan laracheck:deploy` albo automatycznie z `LARACHECK_RELEASE`. Znaczniki deployów na wykresach, nowe błędy i regresje każdego wydania, porównanie p95, 5xx i wyjątków przed deployem i po nim. |
| **Sesje i nagrania** | Nagrania sesji użytkowników (rrweb) z osią czasu: odsłony, requesty do serwera, wyjątki PHP i błędy JS. Kliknięcie zdarzenia przewija nagranie do tej chwili. Z błędu i z trace'a jest przycisk „Obejrzyj nagranie sesji”. |
| **Requesty** | Endpointy z liczbą wywołań, średnim czasem, p95 i odsetkiem 4xx/5xx. Najwolniejsze wywołania i pełny trace każdego requestu. |
| **Web Vitals** | LCP, INP, CLS, FCP i TTFB z prawdziwych wizyt (p75 jak w Google Search Console), per strona i urządzenie. |
| **Logi** | Wszystko z `Log::*` od wybranego poziomu, z wyszukiwaniem, powiązane z requestem lub jobem, który je zapisał. |
| **SQL** | Trzy zestawienia: podejrzenia **N+1**, **wolne zapytania** (od `LARACHECK_SLOW_QUERY_MS`) i wszystkie zapytania. Na stronie po 10 pozycji, pełne listy ze stronicowaniem i sortowaniem. Miejsce w kodzie (`plik:linia`) i kolorowanie składni SQL. |
| **Wychodzące HTTP** | Hosty, czasy, błędy połączeń. |
| **Kolejki** | Joby: udane, nieudane i ponawiane, z czasem wykonania i treścią wyjątku. |
| **Scheduler** | Każde uruchomienie zadania crona, jego status, kod wyjścia i czas. Harmonogram z najbliższymi uruchomieniami, wykrywanie zadań, które **nie uruchomiły się**, i ostrzeżenie, gdy sam scheduler (cron) przestał działać. |
| **Maile i powiadomienia** | Co wysłano, przez jaki kanał i co się nie udało. |
| **Wyszukiwanie** | Pole wyszukiwania na każdej liście oraz globalna wyszukiwarka **Ctrl/⌘ + K** (także `/`): strony panelu, błędy, sesje, trasy, zapytania, joby, zadania, hosty. Wklejony identyfikator trace'a lub sesji otwiera go od razu. |
| **Ustawienia** | Motyw (systemowy, jasny, ciemny) i język panelu (angielski domyślnie, polski), zapamiętywane w przeglądarce. Podgląd bieżącej konfiguracji. Działa też na telefonie. |
| **Alerty** | E-mail, Slack, Discord albo webhook. Wyzwalacze: nowy błąd, regresja, liczba błędów, nagły wzrost jednego błędu, p95 czasu odpowiedzi, odsetek odpowiedzi 5xx, Web Vitals, wolne zapytania SQL, zapytania do konkretnej tabeli, N+1, wpisy w logach, nieudane joby, pominięte i nieudane zadania crona, martwy scheduler, wywołania HTTP oraz maile i powiadomienia. Filtry: backend lub frontend (błędy JavaScript), treść błędu, trasa, tabela, fragment SQL, próg czasu zapytania, poziom logu, klasa joba, host. |
| **Podsumowanie tygodnia** | Mail co tydzień: błędy, nowe błędy, regresje, najwolniejsze endpointy, nieudane joby i cron, porównane z poprzednim tygodniem. |

## Jak to działa

- Paczka nasłuchuje zdarzeń Laravela: wyjątków, `QueryExecuted`, `RequestHandled`, zdarzeń kolejek, schedulera, maili, powiadomień i klienta HTTP. Nie trzeba zmieniać kodu aplikacji.
- Zdarzenia z jednego requestu, joba lub zadania crona są buforowane i zapisywane jedną serią **po wysłaniu odpowiedzi** do przeglądarki (`terminate`), więc użytkownik na nie nie czeka.
- Dane trafiają do tabel `laracheck_*` w bazie aplikacji. Wspierane bazy to MySQL, MariaDB, PostgreSQL i SQLite. Tabele można przenieść na osobne połączenie (`LARACHECK_DB_CONNECTION`).
- Laracheck nie zapisuje:
  - własnego panelu ani zapytań, które sam wykonuje;
  - wartości parametrów SQL;
  - nagłówków `Authorization` i `Cookie` ani pól typu `password` i `token`.
- Problem z zapisem, np. brak tabel, nigdy nie przerywa działania aplikacji.

### Frontend: błędy JS i nagrania sesji

Do każdej strony HTML aplikacji laracheck dokleja mały skrypt (≈9 KB, `<script async>` zaraz po `<meta charset>`). Bez zmian w kodzie, także w aplikacjach z Inertia, Livewire czy Vite. Jeśli wolisz wstawić go sam, ustaw `LARACHECK_BROWSER_INJECT=false` i dodaj `@laracheckBrowser` do layoutu.

- Zbiera nieobsłużone błędy i odrzucone obietnice (`window.onerror`, `unhandledrejection`), odsłony (także `pushState` w SPA) i breadcrumbs: kliknięcia, `fetch`/XHR ze statusem, `console.error`.
- Nagrywa sesję przez [rrweb](https://github.com/rrweb-io/rrweb). Biblioteka (73 KB) ładuje się dopiero dla sesji, które są nagrywane:
  - `LARACHECK_REPLAY_SAMPLE_RATE` (domyślnie 10%) sesji jest nagrywanych w całości;
  - w pozostałych ostatnia minuta jest trzymana w pamięci i wysyłana tylko wtedy, gdy wystąpi błąd JavaScript.
- **Łączenie z serwerem:** sesja ma swój identyfikator. Strona wysyła go w ciasteczku `laracheck_sid`, a każdy `fetch` i XHR do tej samej domeny w nagłówku `X-Laracheck-Session`. Dzięki temu requesty i wyjątki PHP zapisują się z identyfikatorem sesji. Serwer odpowiada nagłówkiem `X-Laracheck-Trace`, który trafia do breadcrumbs błędów JS, a odsłona zna trace requestu, który wyrenderował stronę. Różnicę zegarów przeglądarki i serwera laracheck mierzy i koryguje, więc wszystko ląduje na wspólnej osi czasu nagrania.
- **Prywatność:** treść pól formularzy nigdy nie jest nagrywana. `data-laracheck-mask` zakrywa tekst elementu, `data-laracheck-block` wycina element z nagrania, a `LARACHECK_REPLAY_MASK_TEXT=true` zakrywa cały tekst.
- Dane trafiają na `POST /laracheck/ingest` w Twojej aplikacji: skompresowane gzipem, z limitem rozmiaru i limitem żądań na IP.

```js
// opcjonalnie, w kodzie frontendu
window.Laracheck?.captureException(error, { orderId: 42 });
window.Laracheck?.addBreadcrumb('cart', 'Dodano produkt');
window.Laracheck?.setContext({ plan: 'pro' });
```
- We własnych testach aplikacji (phpunit, Pest) laracheck jest domyślnie wyłączony.

## Konfiguracja

Wszystko działa bez konfiguracji. Najczęściej zmieniane ustawienia w `.env`:

| Zmienna | Domyślnie | Opis |
|---|---|---|
| `LARACHECK_ENABLED` | włączony (poza testami) | Wyłącznik. |
| `LARACHECK_PATH` | `laracheck` | Adres panelu. |
| `LARACHECK_ALLOWED_EMAILS` | – | Kto ma dostęp na produkcji. |
| `LARACHECK_SAMPLE_RATE` | `1.0` | Jaka część requestów i jobów zapisuje dane wydajności. Błędy są zapisywane zawsze. Przy dużym ruchu ustaw np. `0.2`. |
| `LARACHECK_RETENTION_DAYS` | `14` | Po ilu dniach usuwać surowe zdarzenia. Błędy (issues) zostają. |
| `LARACHECK_DB_CONNECTION` | połączenie domyślne | Osobna baza na dane monitoringu. |
| `LARACHECK_RELEASE` | – | Np. SHA commita. Pokazuje, w którym wydaniu pojawił się błąd. |
| `LARACHECK_CAPTURE_BODY` | `false` | Czy zapisywać treść requestu przy błędzie (z zamaskowanymi polami). |
| `LARACHECK_SLOW_QUERY_MS` | `100` | Od ilu ms zapytanie trafia do „Slow queries”. |
| `LARACHECK_LOCALE` | `en` | Domyślny język panelu i maili z alertami (`en`, `pl`). Każdy może go zmienić u siebie w Settings. |
| `LARACHECK_THEME` | `system` | Domyślny motyw: `system`, `light`, `dark`. |
| `LARACHECK_BROWSER` | `true` | SDK przeglądarki (błędy JS, sesje, nagrania). |
| `LARACHECK_BROWSER_INJECT` | `true` | Automatyczne dodawanie skryptu do stron HTML. Przy `false` użyj `@laracheckBrowser`. |
| `LARACHECK_REPLAY_SAMPLE_RATE` | `0.1` | Jaka część sesji jest nagrywana w całości. |
| `LARACHECK_REPLAY_ERROR_SAMPLE_RATE` | `1.0` | Jaka część pozostałych sesji zachowuje ostatnią minutę przed błędem JS. |
| `LARACHECK_REPLAY_MASK_TEXT` | `false` | Zakrywa w nagraniach cały tekst strony. |
| `LARACHECK_SOURCEMAPS_PATH` | `public/` | Folder z plikami `.map` (ten sam układ co `public/`), gdy trzymasz mapy poza serwerem WWW. W Vite włącz `build.sourcemap: 'hidden'`. |
| `LARACHECK_EDITOR` | – | Domyślny edytor dla linków przy plikach (`phpstorm`, `vscode`, `cursor`, `zed`…). Każdy może go zmienić u siebie w Settings. |
| `LARACHECK_LOG_LEVEL` | `info` | Od jakiego poziomu zapisywać logi (`LARACHECK_LOGS=false` wyłącza). |
| `LARACHECK_DIGEST_EMAILS` | – | Odbiorcy cotygodniowego podsumowania (po przecinku). |
| `LARACHECK_GITHUB_REPO` | – | `owner/repo` dla przycisku „Create GitHub issue”. |
| `LARACHECK_UPDATE_CHECK` | `true` | Sprawdzanie nowych wersji laracheck (wysyłana jest tylko nazwa paczki). |

Pełna konfiguracja: `php artisan vendor:publish --tag=laracheck-config`.

## Komendy

| Komenda | Co robi |
|---|---|
| `php artisan laracheck:install` | Tworzy lub aktualizuje tabele. |
| `php artisan laracheck:test` | Zapisuje testowy wyjątek. |
| `php artisan laracheck:update` | Aktualizuje paczkę, uruchamia nowe migracje i sprawdza działanie. |
| `php artisan laracheck:deploy [release]` | Zaznacza deploy (domyślnie `LARACHECK_RELEASE` albo commit z gita). Najlepiej na końcu skryptu wdrożenia. |
| `php artisan laracheck:digest --to=ty@firma.pl` | Wysyła podsumowanie tygodnia od razu. |
| `php artisan laracheck:alerts` / `laracheck:prune` | Uruchamiane przez scheduler: alerty progowe i kontrola harmonogramu / czyszczenie starych danych. |

## Użycie w kodzie (opcjonalnie)

```php
use Phpguard\Laracheck\Facades\Laracheck;

Laracheck::captureException($e, ['order_id' => $order->id]);   // obsłużony wyjątek z kontekstem
Laracheck::addBreadcrumb('checkout', 'Koszyk zwalidowany');

// w testach aplikacji: zdarzenia w pamięci zamiast bazy
$store = Laracheck::fake();
```

## Ograniczenia

- Dane leżą w bazie aplikacji. Przy bardzo dużym ruchu ustaw `LARACHECK_SAMPLE_RATE` albo osobne połączenie bazy.
- Błędy JS są grupowane po klasie i treści komunikatu (nazwy plików i funkcji zmieniają się przy każdym buildzie).
- Brak profilowania na poziomie funkcji.
- Jedna aplikacja to jeden panel. Nie ma widoku łączącego kilka aplikacji.
- Brak przypisywania błędów do osób i komentarzy.

## Rozwój

Panel to widoki Blade + Tailwind CSS v4 skompilowany do `resources/dist/laracheck.css` (razem z czcionkami Geist). Skrypty (`resources/js`: SDK przeglądarki, rejestrator i odtwarzacz rrweb, skrypt panelu) bundluje esbuild do `resources/dist`. Gotowe pliki są w repozytorium, więc aplikacje instalujące paczkę nie potrzebują Node. Po zmianie widoków, `resources/css` lub `resources/js`:

```bash
npm install && npm run build      # albo: npm run watch (tylko CSS)
```

Teksty panelu są po angielsku w widokach (`I18n::t('…')`), a polskie tłumaczenia w `lang/pl.json`. Test pilnuje, żeby każdy tekst miał tłumaczenie.

Testy:

```bash
composer install
vendor/bin/phpunit                                            # SQLite w pamięci
LARACHECK_TEST_DB=mysql LARACHECK_TEST_DB_PORT=3306 vendor/bin/phpunit   # także mariadb / pgsql
```
