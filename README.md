# LMSTauronPowerOutagesPlugin

Wtyczka dla [LMS](https://lms.org.pl/) / [LMS-PLUS](https://lms-plus.org): na stronie powitalnej pokazuje planowane wyłączenia energii elektrycznej w obszarze obsługiwanym przez Tauron Dystrybucję (na podstawie danych zapisanych w pliku cache).

## Spis treści

- [Funkcje](#funkcje)
- [Wymagania](#wymagania)
- [Instalacja](#instalacja)
- [Konfiguracja](#konfiguracja)
- [Skrypty CLI i plik `lms.ini`](#skrypty-cli-i-plik-lmsini)
- [Odświeżanie cache (cron)](#odświeżanie-cache-cron)
- [Powiadomienia SMS](#powiadomienia-sms)
- [Powiadomienia Telegram](#powiadomienia-telegram)
- [Uprawnienia w LMS](#uprawnienia-w-lms)
- [Identyfikatory obszaru](#identyfikatory-obszaru-provincegaid-districtgaid-communegaid)
- [Filtr lokalizacji (tylko wybrane miasto)](#filtr-lokalizacji-tylko-wybrane-miasto)
- [Wdrożenie plików (SELinux)](#wdrożenie-plików-selinux)
- [Ograniczenia](#ograniczenia)
- [Bezpieczeństwo](#bezpieczeństwo)
- [Licencja](#licencja)
- [Publikacja na GitHub](#publikacja-na-github)
- [Autor](#autor)

## Funkcje

- Panel na stronie powitalnej z listą zaplanowanych wyłączeń dla wybranego obszaru (identyfikatory odpowiadające województwu, powiatowi, rejonowi Tauron).
- Opcjonalny **filtr po nazwie miejscowości** (`tauron.location_filter`) — np. tylko Knurów, bez sąsiednich miast z tego samego rejonu API.
- Dane pochodzą z żądań HTTP wykonywanych przez [publiczną stronę wyłączeń Tauron](https://www.tauron-dystrybucja.pl/wylaczenia/wylaczenia-oddzialy). Wtyczka odtwarza te żądania na podstawie analizy ruchu sieciowego (**reverse engineering**). To **nie jest** oficjalne, udokumentowane API — format i dostępność mogą się zmienić bez ostrzeżenia.
- Konfiguracja przez standardową listę ustawień LMS (`tauron.*`) oraz import wartości startowych z pliku eksportu (`docs/configexport-tauron-wartoscglobalna.ini`).
- Opcjonalnie: powiadomienia SMS i Telegram (PostgreSQL + skrypty CLI).

## Wymagania

| Element | Uwagi |
|--------|--------|
| LMS / LMS-PLUS | Instalacja z obsługą wtyczek. |
| PHP | Zgodnie z wymaganiami instalacji LMS (w typowym LMS-PLUS: **PHP ≥ 8.1** — sprawdź `composer.json` w katalogu głównym LMS). |
| Rozszerzenia PHP | M.in. **curl**, **json** (standardowo włączone). |
| Composer | Zależności LMS w katalogu głównym (`vendor/autoload.php`). |
| PostgreSQL | Wymagany **tylko** przy włączaniu powiadomień SMS/Telegram (skrypty `.sql` pod PostgreSQL). |

## Instalacja

1. Skopiuj katalog wtyczki do katalogu pluginów LMS:

   ```text
   <ścieżka-do-lms>/plugins/LMSTauronPowerOutagesPlugin/
   ```

2. W **katalogu głównym LMS** zainstaluj zależności Composera:

   ```bash
   composer install
   ```

   Aktualizacja zależności (np. po zmianach w `composer.json` LMS):

   ```bash
   composer update
   ```

   W środowisku produkcyjnym możesz użyć:

   ```bash
   composer install --no-dev
   ```

3. W interfejsie LMS włącz wtyczkę: **Konfiguracja** → **Wtyczki**.

## Konfiguracja

Parametry wtyczki (`tauron.*`) są **zapisywane w bazie danych LMS** (globalna lista konfiguracji), a nie w pliku `lms.ini`.

1. Zaimportuj domyślne wartości startowe z pliku eksportu do bazy (lub dodaj klucze `tauron.*` ręcznie w interfejsie):

   ```text
   docs/configexport-tauron-wartoscglobalna.ini
   ```

   Ten plik jest **formatem importu** wartości globalnych do bazy — nie umieszcza się go w `lms.ini`.

2. Dostosuj parametry w liście konfiguracji:

   ```text
   <ścieżka-do-lms>/?m=configlist
   ```

### Klucze konfiguracji (`tauron.*`)

| Klucz | Opis |
|-------|------|
| `tauron.api_url` | Bazowy URL API (domyślnie `https://www.tauron-dystrybucja.pl/waapi`). |
| `tauron.province` | Identyfikatory województw (`provinceGAID`), **wiele wartości po przecinku**. |
| `tauron.district` | Identyfikatory powiatów (`districtGAID`), **wiele wartości po przecinku**. |
| `tauron.commune` | Identyfikatory rejonów Tauron (`communeGAID`), **wiele wartości po przecinku**; puste — zapytania bez filtra. **To nie jest filtr po nazwie miasta.** |
| `tauron.location_filter` | Fragment tekstu w polu `Message` (np. `Knurów`); wiele wartości po przecinku — wystarczy jeden pasujący. Puste — bez filtrowania po lokalizacji. |
| `tauron.forward_days` | Horyzont dni do przodu przy budowie zakresu dat dla API. |
| `tauron.filename` | Nazwa pliku cache (względem `plugins/.../LMSTauronPowerOutagesPlugin/var/`) **lub** ścieżka absolutna. |
| `tauron.time_in_cache` | TTL cache w **sekundach** (po tym czasie cache uznaje się za przeterminowany). |
| `tauron.inline_refresh` | `true` / `false` — krótkie odświeżenie z poziomu żądania WWW, gdy cache jest przeterminowany (produkcja: zwykle `false` + cron). |
| `tauron.timeout` | Timeout HTTP (sekundy). |
| `tauron.health_max_age` | Po ilu **sekundach** bez próby pobrania źródło uznaje się za niesprawdzone (domyślnie `900`). |
| `tauron.user_agent` | Nagłówek `User-Agent` dla żądań do serwera Tauron. |
| `tauron.sms_url` | URL bramki SMS (skrypt dopasowany do **AlfaSMS** — inna bramka może wymagać zmian w kodzie). |
| `tauron.sms_numbers` | Numery odbiorców, **bez prefiksu kraju** (skrypt dodaje `+48`). |
| `tauron.telegram_bot_token` | Token bota z @BotFather. |
| `tauron.telegram_chat_ids` | Identyfikatory czatów/kanałów, **po przecinku**. |

Filtr `tauron.location_filter` stosuje się przy pobieraniu cache, na stronie powitalnej oraz w skryptach SMS/Telegram — wpisy bez pasującego fragmentu w polu `Message` są pomijane.

## Skrypty CLI i plik `lms.ini`

Skrypty w katalogu `bin/` **nie wykrywają** automatycznie lokalizacji `lms.ini`. Na początku każdego z nich ustaw ścieżkę do pliku `lms.ini` — jest on potrzebny do uruchomienia silnika LMS (m.in. **połączenie z bazą**, `directories.sys_dir`, `directories.lib_dir`). **Wartości `tauron.*` skrypty odczytują z bazy danych** (tak jak WWW), przez `ConfigHelper`, po nawiązaniu połączenia z bazą.

```php
$CONFIG_FILE = '/etc/lms/lms.ini';
```

Dotyczy to m.in.:

- `bin/lms-tauron-refresh-cache.php`
- `bin/lms-tauron-notify-sms.php`
- `bin/lms-tauron-notify-telegram.php`

Ponadto w `lms.ini` muszą być poprawne `directories.sys_dir` i `directories.lib_dir` oraz w katalogu LMS musi istnieć `vendor/autoload.php`.

## Odświeżanie cache (cron)

Strona powitalna nie powinna polegać na długim żądaniu do serwera Tauron przy każdym wejściu użytkownika. Domyślnie dane są czytane z pliku cache; odświeżanie wykonuj w tle (np. co 5–10 minut):

```bash
php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-refresh-cache.php
```

Usunięcie pliku cache (bez ponownego pobrania w tej samej komendzie):

```bash
php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-refresh-cache.php --clear
```

Obsługiwane są także aliasy: `--clear-cache` oraz argument `clear`.

## Stan źródła (health check)

Po każdym pobraniu wtyczka zapisuje wynik w pliku `<cache>.status` obok pliku cache. Na tej podstawie:

- **Panel na stronie powitalnej** pokazuje, czy źródło Tauron działa. Przy awarii widać błąd i datę ostatnich poprawnych danych zamiast informacji o braku wyłączeń.
- **Konsola i monitoring** (Nagios/Icinga), bez zapytania do API:

```bash
php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-refresh-cache.php --status
```

| Kod wyjścia | Znaczenie |
|-------------|-----------|
| `0` | Źródło działa. Wynik podaje liczbę wyłączeń przed filtrem lokalizacji i po nim. |
| `2` | Źródło nie działa albo nie było sprawdzane dłużej niż `tauron.health_max_age` (np. nie działa cron). |
| `3` | Nie było jeszcze żadnej próby pobrania. |

## Powiadomienia SMS

Skrypt CLI synchronizuje wpisy z pliku cache do tabeli `alfa_plugin_tauron` i wysyła SMS dla dzisiejszych wyłączeń, które nie mają jeszcze flagi `sms_notify`.

1. Utwórz tabelę w PostgreSQL (wybierz **jeden** wariant):

   - **Produkcja / istniejąca baza (bez kasowania danych):** idempotentny schemat bez `DROP`:

     ```bash
     psql -U lms -d lms -f plugins/LMSTauronPowerOutagesPlugin/bin/schema-alfa_plugin_tauron.sql
     ```

   - **Świeża instalacja lub świadomy reset:** skrypt z `DROP TABLE` — **usuwa** wcześniejszą tabelę i dane:

     ```bash
     psql -U lms -d lms -f plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-notify-sms.sql
     ```

   Szczegóły ostrzeżeń są w nagłówku pliku `lms-tauron-notify-sms.sql`.

2. Ustaw w konfiguracji LMS (globalne klucze w bazie, `?m=configlist`) m.in. `tauron.sms_url` i `tauron.sms_numbers`.

3. Cron (np. co 10–15 minut, **po** odświeżeniu cache):

   ```bash
   */10 * * * * php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-notify-sms.php
   ```

Wysyłka używa HTTPS z weryfikacją certyfikatu (`CURLOPT_SSL_VERIFYPEER` / `VERIFYHOST`). Implementacja `sendSms` jest pod **AlfaSMS** — przy innej bramce konieczna może być zmiana formatu żądania w kodzie.

Test wysyłki (na wszystkie numery z `tauron.sms_numbers`):

```bash
php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-notify-sms.php --test
```

Opcjonalnie własna treść jako drugi argument (bez zmiany bazy ani flag `sms_notify`):

```bash
php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-notify-sms.php --test "Moja wiadomosc testowa"
```

## Powiadomienia Telegram

1. Utwórz bota w [@BotFather](https://t.me/BotFather), ustaw w konfiguracji globalnej w bazie (`?m=configlist`) klucze `tauron.telegram_bot_token` i `tauron.telegram_chat_ids` (wiele ID po przecinku).

2. Jeśli tabela z SMS już istnieje, dodaj kolumnę:

   ```bash
   psql -U lms -d lms -f plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-notify-telegram.sql
   ```

3. Cron — po `lms-tauron-refresh-cache.php` skrypt wczytuje cache, uzupełnia tabelę i wysyła wiadomości dla dzisiejszych wierszy z `telegram_notify = false`:

   ```bash
   */10 * * * * php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-notify-telegram.php
   ```

Test wysyłki Telegram (bez zmiany bazy):

```bash
php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-notify-telegram.php --test
```

Opcjonalnie własna treść HTML jako drugi argument po `--test` (np. `<b>Test</b>`).

## Uprawnienia w LMS

Wtyczka rejestruje uprawnienie **`tauronpoweroutages_full_access`** (etykieta w interfejsie: Tauron power outages). Nadaj je roli użytkowników, które mają widzieć panel na stronie powitalnej — zgodnie z polityką dostępu w Twojej instalacji LMS.

## Identyfikatory obszaru (`provinceGAID`, `districtGAID`, `communeGAID`)

Żeby dopasować obszar do tego, co wysyła strona Tauron, odczytaj parametry żądania HTTP z monitora sieci (to samo podejście co przy odtwarzaniu endpointu).

1. Otwórz: [Tauron — wyłączenia według oddziałów](https://www.tauron-dystrybucja.pl/wylaczenia/wylaczenia-oddzialy).
2. **F12** → zakładka **Sieć** (Network).
3. Wybierz województwo, powiat oraz opcjonalnie gminę, następnie kliknij **Sprawdź**.
4. Znajdź żądanie **GET** (np. ścieżka zawiera `/outages/area`) z parametrami m.in. `provinceGAID`, `districtGAID`, `communeGAID` — to są wartości do wpisania w `tauron.province`, `tauron.district`, `tauron.commune`.

Przykładowe żądanie (wartości dat i znacznik `_` mogą się różnić):

```text
https://www.tauron-dystrybucja.pl/waapi/outages/area?provinceGAID=24&districtGAID=6&fromDate=2023-06-15T16%3A17%3A12.044Z&toDate=2023-06-20T16%3A17%3A12.044Z&communeGAID=502&_=1686844208220
```

| Przykład | Identyfikator | Klucz w konfiguracji |
|----------|---------------|----------------------|
| rejon Tauron (obejmuje m.in. Knurów i Zabrze) | `communeGAID`: 502 | `tauron.commune` |
| tylko Knurów (po nazwie w Message) | `Knurów` | `tauron.location_filter` |
| powiat gliwicki | `districtGAID`: 6 | `tauron.district` |
| województwo śląskie | `provinceGAID`: 24 | `tauron.province` |

Żądanie może zawierać więcej parametrów niż te wykorzystywane przez wtyczkę.

**Uwaga:** `communeGAID` w API Tauron to **rejon obsługi**, a nie pojedyncza gmina. Ten sam identyfikator (np. `502` w powiecie gliwickim) może zwracać wyłączenia z wielu miejscowości (Knurów, Zabrze, Rybnik itd.). Samo ustawienie `tauron.commune` **nie ogranicza** listy do jednego miasta.

## Filtr lokalizacji (tylko wybrane miasto)

Gdy interesuje Cię konkretne miasto (np. **Knurów**), ustaw **`tauron.location_filter`** — wtyczka zostawi tylko wpisy, w których pole `Message` z API zawiera podany tekst (bez rozróżniania wielkości liter).

Przykład konfiguracji dla Knurów w powiecie gliwickim:

| Klucz | Przykładowa wartość | Uwagi |
|-------|---------------------|--------|
| `tauron.province` | `24` | woj. śląskie |
| `tauron.district` | `6` | powiat gliwicki |
| `tauron.commune` | `502` | opcjonalnie — zawęża zapytanie do rejonu Tauron (można zostawić puste) |
| `tauron.location_filter` | `Knurów` | **wymagane**, jeśli chcesz wykluczyć np. Zabrze z tego samego rejonu |

Wiele fragmentów (OR): `Knurów,Knurów Centrum` — wystarczy dopasowanie jednego.

Po zmianie konfiguracji odśwież cache:

```bash
sudo -u apache php /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/bin/lms-tauron-refresh-cache.php
```

Na stronie powitalnej pojawi się etykieta **„Filtr lokalizacji: …”**. Liczba wpisów w cache po filtrze może być **0**, mimo że API Tauron zwraca wyłączenia w sąsiednich miastach — to oczekiwane zachowanie.

Sam wpis `tauron.location_filter` w bazie LMS **nie wystarczy** — wtyczka musi mieć w kodzie obsługę filtra (klasa `TauronPowerOutagesFetcher`, metoda `filterItemsByLocation`). Sprawdzenie:

```bash
grep -c filterItemsByLocation plugins/LMSTauronPowerOutagesPlugin/lib/TauronPowerOutagesFetcher.php
```

Wynik **0** oznacza starą wersję pliku — zaktualizuj katalog wtyczki.

## Wdrożenie plików (SELinux)

Na systemach z **SELinux w trybie Enforcing** (np. RHEL, AlmaLinux, Rocky) pliki skopiowane z katalogu domowego (`/home/...`) do `var/www/html/...` często dostają etykietę `user_home_t`. Apache wtedy zgłasza:

```text
Permission denied ... TauronPowerOutagesHandler.php
```

Po skopiowaniu lub aktualizacji plików wtyczki ustaw właściwy kontekst:

```bash
sudo restorecon -Rv /ścieżka/do/lms/plugins/LMSTauronPowerOutagesPlugin/
```

Właściciel plików serwowanych przez Apache powinien być **`apache:apache`** (lub użytkownik, pod którym działa `httpd`). Katalog `var/` wtyczki (cache) musi być zapisywalny dla tego użytkownika.

## Ograniczenia

- Brak gwarancji zgodności z przyszłymi zmianami po stronie Tauron Dystrybucji.
- Wtyczka nie zastępuje oficjalnych kanałów informacji o wyłączeniach.

## Bezpieczeństwo

- **Nie commituj** tokenów Telegram, URL-i bramek SMS z hasłami ani pełnych list numerów w repozytorium — przechowuj je w **konfiguracji globalnej w bazie** (lista konfiguracji LMS) lub zgodnie z polityką wdrożenia.
- Ogranicz dostęp do pliku `lms.ini` (w tym danych do bazy), do **bazy danych** oraz do katalogu z cache (np. `var/` wtyczki lub ścieżka absolutna w `tauron.filename`).
- Zgłaszanie podatności: [SECURITY.md](SECURITY.md).

## Licencja

Projekt jest udostępniany na licencji **GNU General Public License v2.0 only** (GPL-2.0-only), zgodnie z typową licencją LMS — zobacz plik [LICENSE](LICENSE).

## Publikacja na GitHub

- **Osobne repozytorium tylko dla wtyczki:** katalog `LMSTauronPowerOutagesPlugin` może być korzeniem repozytorium (jedna historia Git, jeden `origin`). Plik [.gitignore](.gitignore) ignoruje m.in. `var/` (cache) oraz katalog `.git/` zagnieżdżony w środku — ten ostatni wpis ma sens, gdy wtyczkę osadzasz **wewnątrz** większego drzewa i nie chcesz przypadkowo dodać metadanych podrepozytorium do commita nadrzędnego.
- **Wtyczka jako podkatalog większego monorepo (np. pełny LMS):** nie trzymaj drugiego, „własnego” `.git` wewnątrz `plugins/LMSTauronPowerOutagesPlugin/` — usuń zagnieżdżone metadane albo użyj [submodule](https://git-scm.com/book/en/v2/Git-Tools-Submodules) / osobnego klonu, żeby uniknąć dwóch nakładających się historii.
- Przed pierwszym publicznym `push`: przeskanuj historię pod kątem sekretów (patrz [SECURITY.md](SECURITY.md)).

## Zrzut ekranu

![Widok wtyczki planowanych wyłączeń Tauron w LMS](docs/tauron-power-outages.png)

## Autor

Łukasz Kopiszka — [kopiszka.xyz](https://kopiszka.xyz)
