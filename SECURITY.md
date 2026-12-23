# Bezpieczeństwo

## Zgłaszanie podatności

Jeśli znajdziesz problem bezpieczeństwa we **wtyczce LMSTauronPowerOutagesPlugin** (nie w całym LMS — ten projekt obejmuje tylko ten katalog wtyczki), zgłoś go w sposób prywatny do maintainera (np. przez [kontakt autora w README](README.md#autor) lub prywatny issue w repozytorium, jeśli jest włączone).

Podaj: wersję / commit, krok odtworzenia, ocenę wpływu. Nie publikuj exploitów przed uzgodnieniem minimalnego czasu na poprawkę.

## Sekrety w repozytorium i historii

Przed pierwszym publicznym `push` warto przeskanować historię Git pod kątem przypadkowo zacommitowanych tokenów (np. [gitleaks](https://github.com/gitleaks/gitleaks), `git log -S` po znanych prefiksach). Nie umieszczaj tokenów Telegram, haseł do bramek SMS ani prawdziwych numerów w repozytorium — przechowuj je w **bazie danych LMS** (globalna konfiguracja / lista konfiguracji), a nie w plikach wersjonowanych w Git; chronij także kopie zapasowe bazy i plik `lms.ini` (dane dostępu do bazy).
