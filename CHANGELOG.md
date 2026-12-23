# Changelog

## [1.1.1] - 2026-12-23

### Zmieniono
- Panel na stronie powitalnej widzą tylko użytkownicy z uprawnieniem `tauronpoweroutages_full_access` oraz superużytkownik.

## [1.1.0] - 2026-12-23

### Dodano
- Stan źródła Tauron w panelu na stronie powitalnej i opcja `--status` w `bin/lms-tauron-refresh-cache.php` (kody wyjścia dla Nagios/Icinga).
- Filtr `tauron.location_filter` po nazwie miejscowości.
- Powiadomienia SMS i bezpieczny schemat bazy bez `DROP`.

### Zmieniono
- `bin/tauron-refresh-cache.php` nazywa się teraz `bin/lms-tauron-refresh-cache.php`.
- `bin/lms-notify-telegram-tauron.*` nazywa się teraz `bin/lms-tauron-notify-telegram.*`.
- Plik konfiguracji startowej, film i zrzut ekranu są w katalogu `docs/`.

## [1.0.0] - 2026-12-08

### Dodano
- Początkowa wersja pluginu: lista wyłączeń energii Tauron na stronie powitalnej i w szczegółach węzła, powiadomienia Telegram.
