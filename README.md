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

## Co zbiera

| Obszar | Co widać w panelu |
|---|---|
| **Błędy** (jak Sentry) | Stack trace z kodem źródłowym, w którym ramki frameworka są zwinięte. Te same błędy grupują się w jeden wpis. Do tego statusy (nierozwiązany, rozwiązany, ignorowany) z wykrywaniem regresji, request, użytkownik, breadcrumbs (zapytania, logi, HTTP) i release. |
| **Requesty** | Endpointy z liczbą wywołań, średnim czasem, p95 i odsetkiem 4xx/5xx. Najwolniejsze wywołania i pełny trace każdego requestu. |
| **SQL** | Najdroższe zapytania, miejsce w kodzie (`plik:linia`) i automatyczne wykrywanie **N+1**. |
| **Wychodzące HTTP** | Hosty, czasy, błędy połączeń. |
| **Kolejki** | Joby: udane, nieudane i ponawiane, z czasem wykonania i treścią wyjątku. |
| **Scheduler** | Każde uruchomienie zadania crona, jego status, kod wyjścia i czas. |
| **Maile i powiadomienia** | Co wysłano, przez jaki kanał i co się nie udało. |
| **Wygląd** | Jasny i ciemny motyw (według ustawień systemu), działa też na telefonie. |
| **Alerty** | E-mail, Slack, Discord albo webhook. Wyzwalacze: nowy błąd, regresja, liczba wyjątków, p95 czasu odpowiedzi, nieudane joby i zadania crona. |

## Jak to działa

- Paczka nasłuchuje zdarzeń Laravela: wyjątków, `QueryExecuted`, `RequestHandled`, zdarzeń kolejek, schedulera, maili, powiadomień i klienta HTTP. Nie trzeba zmieniać kodu aplikacji.
- Zdarzenia z jednego requestu, joba lub zadania crona są buforowane i zapisywane jedną serią **po wysłaniu odpowiedzi** do przeglądarki (`terminate`), więc użytkownik na nie nie czeka.
- Dane trafiają do tabel `laracheck_*` w bazie aplikacji. Wspierane bazy to MySQL, MariaDB, PostgreSQL i SQLite. Tabele można przenieść na osobne połączenie (`LARACHECK_DB_CONNECTION`).
- Laracheck nie zapisuje:
  - własnego panelu ani zapytań, które sam wykonuje;
  - wartości parametrów SQL;
  - nagłówków `Authorization` i `Cookie` ani pól typu `password` i `token`.
- Problem z zapisem, np. brak tabel, nigdy nie przerywa działania aplikacji.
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

Pełna konfiguracja: `php artisan vendor:publish --tag=laracheck-config`.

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
- Brak SDK dla JavaScriptu (błędy z przeglądarki), session replay i profilowania na poziomie funkcji.
- Jedna aplikacja to jeden panel. Nie ma widoku łączącego kilka aplikacji.
- Brak przypisywania błędów do osób i komentarzy.

## Rozwój

Panel to widoki Blade + Tailwind CSS v4 skompilowany do `resources/dist/laracheck.css` (razem z czcionkami Geist). Gotowy plik jest w repozytorium, więc aplikacje instalujące paczkę nie potrzebują Node. Po zmianie widoków lub `resources/css/laracheck.css`:

```bash
npm install && npm run build      # albo: npm run watch
```

Testy:

```bash
composer install
vendor/bin/phpunit                                            # SQLite w pamięci
LARACHECK_TEST_DB=mysql LARACHECK_TEST_DB_PORT=3306 vendor/bin/phpunit   # także mariadb / pgsql
```
