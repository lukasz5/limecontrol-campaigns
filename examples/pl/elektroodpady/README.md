# LimeControl Campaigns · Gminna zbiórka elektroodpadów

Pakiet demonstracyjny dla koordynatora kampanii, operatora punktu i osoby prowadzącej badanie. Gmina Przykładowa, adres punktu, działania, koszty i wszystkie wyniki są fikcyjne. Pliki można wykorzystać w LimeSurvey i w zwykłym arkuszu kalkulacyjnym.

| Plik | Zastosowanie |
| --- | --- |
| [Raport](raport.pdf) | Jednostronicowy przykład dla osoby podejmującej decyzję o kolejnej kampanii. |
| [Wzór rejestru](rejestr-wzor.csv) · [Przykładowe wpisy](rejestr-przyklad.csv) | Pusty nagłówek do własnego rejestru oraz dziewięć tygodni zbiorczych danych jednego punktu. |
| [Ankieta przed kampanią](elektroodpady-przed.lss) · [Ankieta po kampanii](elektroodpady-po.lss) | Dwie osobne struktury ankiet do zaimportowania w LimeSurvey. Agregaty w raporcie ilustrują wynik możliwy po zebraniu odpowiedzi. |

## Okresy pomiaru w przykładzie

Kampania trwała od **31 sierpnia do 6 września 2026 r.** Operator zestawił cztery pełne tygodnie przed kampanią (3–30 sierpnia) oraz pięć pełnych tygodni po niej (7 września – 11 października). Okres kampanii pominięto w porównaniu. Ankiety objęły odrębne, tygodniowe okna **24–30 sierpnia** i **7–13 września**.

## Jak prowadzić rejestr punktu

Otwórz CSV w arkuszu przez import danych tekstowych. Wybierz kodowanie UTF-8 i separator średnik. Pliki mają znacznik BOM ułatwiający rozpoznanie polskich znaków w Excelu. Nagłówki mają stałe nazwy. Każdy wiersz opisuje jeden punkt w jednym tygodniu od poniedziałku do niedzieli.

| Kolumna | Co wpisać |
| --- | --- |
| `punkt_id` | Stały kod punktu, np. `PSZOK01`. |
| `tydzien_od` | Datę poniedziałku w formacie RRRR-MM-DD. Para punkt i data jednoznacznie identyfikuje wpis. Przy korekcie zaktualizuj istniejący wiersz. |
| `okres` | `przed` albo `po`, zgodnie z uzgodnionymi datami porównania. |
| `dni_otwarcia` | Faktyczną liczbę dni otwarcia w tygodniu, od 0 do 7. |
| `liczba_przyjec` | Liczbę zarejestrowanych przyjęć elektroodpadów, jako nieujemną liczbę całkowitą. Jedno przekazanie kilku urządzeń podczas tej samej wizyty liczy się raz. Kolejna wizyta może dotyczyć tego samego gospodarstwa. |
| `uwagi` | Opcjonalne zdarzenie istotne dla porównania, np. awaria wagi, zmiana godzin lub równoległa zbiórka. Wprowadzaj wyłącznie informacje organizacyjne. |

**Zero i brak danych.** Jeśli punkt działał, ale nie zarejestrował przyjęć, wpisz rzeczywistą liczbę dni otwarcia i zero przyjęć. Za cały tydzień potwierdzonego zamknięcia wpisz zero w obu polach. Nieustaloną wartość pozostaw pustą i odnotuj powód w uwagach. Przed zestawieniem sprawdź ciągłość tygodni, unikalność par punkt–data i wyjaśnij dodatnie przyjęcia przy zerowej liczbie dni. Przy brakach wskaż zakres niekompletności. Do wyliczenia częściowego włączaj wyłącznie pary znanych wartości. Przy zerowej sumie dni wskaźnik jest nieokreślony.

**Obliczenie.** Dla każdego okresu zsumuj przyjęcia i podziel przez sumę dni otwarcia. W przykładzie punkt był zwykle czynny we wtorki, czwartki i soboty. W tygodniu od 10 sierpnia uwzględniono jeden zastępczy dzień otwarcia. Sumy z CSV dają 24 przyjęcia przez 12 dni i 39 przez 15 dni, czyli wzrost z **2,0 do 2,6 przyjęcia na dzień otwarcia**. Wcześniej ustalony cel demonstracyjny wynosił co najmniej **2,5**. Liczenie łącznego wskaźnika z sum zachowuje prawidłową wagę tygodni z różną liczbą dni pracy.

## Jak przeprowadzić obie ankiety

1. W panelu LimeSurvey wybierz utworzenie/import ankiety. Zaimportuj osobno każdy plik LSS i zapisz nadane identyfikatory. Formularze otwórz najpierw w podglądzie. Przed użyciem w rzeczywistej gminie zamień nazwę, adresy, godziny i tekst demonstracyjny w obu kopiach. Klucz odpowiedzi uzgodnij z operatorem. Sprawdź anonimowość, wyłączone rejestrowanie IP i źródła wejścia oraz działanie ścieżki dla osoby spoza badanej populacji. Aktywuj każdą ankietę na uzgodniony termin.
2. W każdej fali zaproś osobną próbę pełnoletnich mieszkańców gminy. Powtórz miejsca, dni tygodnia, godziny, sposób zapraszania i formę ankiety. Uwzględnij miejsca poza samym punktem, aby dotrzeć także do osób, które z niego nie korzystają. Zapisz warunki rekrutacji i liczebności. Używaj tego samego zaproszenia i nie podpowiadaj lokalizacji ani godzin. Pomiar zaplanowano dla dwóch niezależnych prób. Nie przewiduje łączenia odpowiedzi konkretnej osoby między falami.
3. Do obliczeń eksportuj **ukończone odpowiedzi i kody odpowiedzi** dla każdej ankiety. Wybierz wywiady z potwierdzoną kwalifikacją (`ELIG=Y`). W liczniku uwzględnij wyłącznie rekordy spełniające jednocześnie `PLACE=A2` i `HOURS=H3`. W przykładzie chodzi o PSZOK przy ul. Przemysłowej 8, czynny we wtorki, czwartki i soboty od 9.00 do 15.00. Klucz służy analitykowi.
4. Mianownik to wszystkie kwalifikujące się ukończone wywiady danej fali. Odpowiedź `DK` i puste pole pozostają w mianowniku. Wykazuj osobno odsetek respondentów z co najmniej jednym `DK` w parze pytań oraz odsetek z co najmniej jednym pustym polem. Jedna osoba może należeć do obu grup. Odpowiedź na opcjonalne pytanie końcowe `SEEN` o zauważenie informacji z kampanii nie zmienia wskaźnika wiedzy.

## Jak sprawdzić liczby w raporcie

| Źródło w przykładzie | Plan lub pomiar początkowy | Wykonanie lub pomiar końcowy |
| --- | --- | --- |
| Rejestr operatora, tygodniowe wiersze CSV | 2,0 przyjęcia/dzień, cel co najmniej 2,5 | 2,6 przyjęcia/dzień |
| Fikcyjne agregaty ankiet, oba wskazania poprawne | 42 ze 100 uprawnionych, cel co najmniej 60% | 55 ze 100 uprawnionych, zmiana o +13 p.p. |
| Przykładowy harmonogram koordynatora | 4 dyżury informacyjne i 2 komunikaty | Zrealizowano wszystkie 6 działań |
| Przykładowe zestawienie kosztów | 2 400 zł | 2 280 zł, wykorzystano 95% budżetu |

Dyżury informacyjne organizowano w ramach kampanii niezależnie od otwarcia PSZOK. W rzeczywistym badaniu dwie fale opisują zmianę wiedzy wśród zrekrutowanych osób. Wnioski o wszystkich mieszkańcach zależą od sposobu doboru próby. Zmianę liczby przyjęć mogą współkształtować sezon, zmiany godzin i inne zbiórki. Przypisanie zmiany samej kampanii wymaga porównania zaplanowanego przed jej rozpoczęciem.
