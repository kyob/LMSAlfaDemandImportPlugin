# LMSAlfaDemandImportPlugin

Plugin importuje zapotrzebowania na usługi z serwisu internet.gov.pl (plik XLSX) do terminarza LMS-PLUS, dla dostawców internetu.

## Funkcje

* Podgląd zgłoszeń z pliku przed zapisem.
* Przypisanie osób, typu, tytułu i terminu do każdego zdarzenia.
* Wspólny początek i odstęp czasowy dla zaznaczonych zgłoszeń.
* Dopasowanie klienta po telefonie, e-mailu i adresie.
* Liczba klientów w budynku i na ulicy.
* Link do mapy.
* Ostrzeżenia o już zaimportowanym zgłoszeniu i powtórzonym adresie.

## Wymagania

* [LMS-PLUS](https://lms.plus/), testowany na wersji 27.83
* PHP 8.1 lub nowszy (testowany na 8.2)
* PostgreSQL
* PhpSpreadsheet (jest w zależnościach LMS-PLUS)

## Instalacja

1. Skopiuj pliki do `<ścieżka-do-lms>/plugins/LMSAlfaDemandImportPlugin/`.
2. W katalogu LMS uruchom `composer dump-autoload --no-scripts --no-dev`.
3. Aktywuj plugin w `Konfiguracja => Wtyczki`.
4. Nadaj użytkownikom uprawnienie „Import zapotrzebowań”.

Plugin nie tworzy tabel w bazie.

## Użycie

1. Pobierz raport ze strony <https://internet.gov.pl/demand_notifications/> („Eksportuj dane”).
2. Otwórz `Terminarz => Import zapotrzebowań` i wgraj plik.
3. Sprawdź podgląd, przypisz osoby i kliknij „Zapisz”.

## Znane ograniczenia

* Maksymalnie 200 wierszy i 2 MB w pliku. Przy dużej liczbie wierszy może być potrzebne wyższe `max_input_vars` w PHP.
* Zdarzenie nie tworzy zgłoszenia helpdesk.
* Klienta można wybrać tylko spośród dopasowanych.
* Duplikaty są wykrywane po znaczniku w notatce zdarzenia.
* Adres bez kodów TERYT w LMS jest porównywany po nazwie miejscowości i ulicy.
* Opis zdarzenia jest zawsze po polsku.
* Działa tylko z PostgreSQL.
* Link „Pokaż na mapie” otwiera Google Maps ze współrzędnymi zgłoszenia.

## Dane osobowe

Raport zawiera dane osób zgłaszających. Plugin zapisuje je w opisie zdarzenia w terminarzu. Wgrany plik nie jest przechowywany.

## Licencja i autor

[GPL-2.0](LICENSE). Autor: Łukasz Kopiszka. Więcej projektów: [kopiszka.xyz](https://kopiszka.xyz).

Plugin udostępniony „tak jak jest”. Autor nie daje gwarancji ani wsparcia. Zgłoszenia przez GitHub Issues, bez terminu odpowiedzi.
