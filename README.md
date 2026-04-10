# LMSTauronPowerOutagesPlugin

Wtyczka dla [LMS](https://lms.org.pl/) / [LMS-PLUS](https://lms-plus.org): wyświetla planowane wyłączenia prądu w obszarach obsługiwanych przez Tauron Dystrybucję.

## Funkcje

- Prezentacja zaplanowanych wyłączeń zgodnie z wybranym obszarem (województwo, powiat, gmina).
- Dane są pobierane z endpointów HTTP używanych przez [stronę wyłączeń Tauron](https://www.tauron-dystrybucja.pl/wylaczenia/wylaczenia-oddzialy) — wtyczka naśladuje te żądania na podstawie **reverse engineeringu** (analiza ruchu w DevTools). To **nie jest** udokumentowane, publiczne API; format i dostępność mogą się zmienić bez ostrzeżenia.
- Konfiguracja przez standardową listę ustawień LMS oraz import domyślnych wartości z pliku eksportu (identyfikatory `provinceGAID`, `districtGAID`, `communeGAID`).

## Wymagania

Zainstalowany [LMS](https://lms.org.pl/) lub [LMS-PLUS](https://lms-plus.org) (zalecane).

## Zrzut ekranu

![Widok wtyczki planowanych wyłączeń Tauron w LMS](tauron-power-outages.png)

## Instalacja

1. Skopiuj katalog wtyczki do katalogu pluginów LMS:

   ```text
   <ścieżka-do-lms>/plugins/LMSTauronPowerOutagesPlugin/
   ```

2. W katalogu głównym LMS uruchom:

   ```bash
   composer update
   ```

   W środowisku produkcyjnem możesz użyć:

   ```bash
   composer update --no-dev
   ```

3. W interfejsie LMS włącz wtyczkę: **Konfiguracja** → **Wtyczki**.

## Konfiguracja

1. Zaimportuj domyślne ustawienia z pliku:

   ```text
   configexport-tauron-wartoscglobalna.ini
   ```

2. Otwórz listę konfiguracji i dostosuj parametry:

   ```text
   <ścieżka-do-lms>/?m=configlist
   ```

## Identyfikatory obszaru (`provinceGAID`, `districtGAID`, `communeGAID`)

Żeby dopasować obszar do tego, co wysyła strona Tauron, trzeba odczytać parametry żądania HTTP z monitora sieci (to samo podejście co przy reverse engineeringu endpointu).

1. Otwórz w przeglądarce: [Tauron — wyłączenia według oddziałów](https://www.tauron-dystrybucja.pl/wylaczenia/wylaczenia-oddzialy).
2. Naciśnij **F12** i przejdź do zakładki **Sieć** (Network).
3. Wybierz województwo, powiat oraz opcjonalnie gminę, następnie kliknij **Sprawdź**.
4. W monitorze sieci znajdź żądanie **GET** (np. pod `/waapi/outages/area`) z parametrami m.in. `provinceGAID`, `districtGAID`, `communeGAID` — to są potrzebne identyfikatory.

Przykładowe żądanie (wartości dat i znacznik `_` mogą się różnić):

```text
https://www.tauron-dystrybucja.pl/waapi/outages/area?provinceGAID=24&districtGAID=6&fromDate=2023-06-15T16%3A17%3A12.044Z&toDate=2023-06-20T16%3A17%3A12.044Z&communeGAID=502&_=1686844208220
```

| Przykład | Identyfikator | Typ w konfiguracji |
|----------|---------------|-------------------|
| miasto Knurów | `communeGAID`: 502 | `commune` |
| powiat gliwicki | `districtGAID`: 6 | `district` |
| województwo śląskie | `provinceGAID`: 24 | `province` |

Żądanie może zawierać więcej parametrów niż te obsługiwane przez wtyczkę.

## Autor

Łukasz Kopiszka — [kopiszka.xyz](https://kopiszka.xyz)
