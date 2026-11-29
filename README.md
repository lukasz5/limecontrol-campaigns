# LimeControl Campaigns

Planer kampanii społecznych dla gmin i organizacji pozarządowych. Wersja 0.3.0 jest osobną wtyczką do LimeSurvey Community Edition. Koordynator może rozpocząć pracę od terminu pierwszego wydarzenia, zanim powstanie ankieta. Interfejs jest dostępny po polsku, angielsku i niemiecku. [English guide](README.en.md)

Samodzielne ćwiczenie zawiera dwie przykładowe ankiety, rejestr CSV, instrukcję i raport. [Pobierz pakiet o zbiórce elektroodpadów](https://limecontrol.eu/campaigns/elektroodpady/elektroodpady-cwiczenie.zip)

## Instalacja

1. W administracji LimeSurvey otwórz menedżer wtyczek, wgraj `LimeControlCampaigns-0.3.0.zip`, zainstaluj i aktywuj **LimeControlCampaigns**. Wtyczkę można zainstalować obok LimeControl Elections.
2. Na koncie koordynatora nadaj globalne uprawnienie **LimeControl Campaigns** w kolumnie tworzenia. Superadministrator posiada to uprawnienie domyślnie. Otwórz **LimeControl Campaigns** w globalnym menu administracyjnym.
3. Utwórz kampanię. Wpisz nazwę, opcjonalnie organizację i cel, a następnie wybierz walutę. Waluta obowiązuje całą kampanię. Właściciel prowadzi własne kampanie ze swojego konta. Przypisanie osoby odpowiedzialnej do zadania służy organizacji pracy.

## Pierwsza kampania

Na przykład gmina planująca zbiórkę elektroodpadów może wpisać dyżur informacyjny wraz z datą, godziną miejscową i adresem punktu. Następnie tworzy zadanie przygotowania komunikatu, przypisuje wykonawcę i termin. Miesięczny kalendarz pokazuje wydarzenia w dniach ich trwania i zadania w dniu upływu terminu. Kliknięcie pozycji prowadzi do jej szczegółów w agendzie.

Przy każdym wpisie podaj planowaną kwotę, a po rozliczeniu koszt rzeczywisty. Puste pole oznacza oczekiwanie na koszt. Zero oznacza potwierdzoną realizację bez wydatków. Budżet sumuje wszystkie pozycje niezależnie od statusu, w tym rzeczywiste koszty odwołanego wydarzenia. Różnica między planem a wykonaniem pojawia się po uzupełnieniu wszystkich kwot rzeczywistych. Korektę planu lub kosztu wpisz w istniejącej pozycji.

## Późniejsze podłączenie ankiety

Otwórz kampanię i rozwiń wybraną kartę ewaluacji. Możesz podać termin, pytanie ewaluacyjne, wskaźnik z jednostką, wartość bazową i docelową, źródło, kryteria, ustalenia oraz decyzję. Na każdej karcie można wskazać jedną istniejącą ankietę, także w przygotowaniu. Ankiety tworzy się lub importuje w LimeSurvey. Po podłączeniu można przejść prosto do panelu ankiety.

Na liście widać ankiety dostępne dla koordynatora z prawem odczytu treści. Odłączenie lub usunięcie ankiety z poziomu aktywnej instalacji LimeSurvey zachowuje wpisy planera i kartę etapu. Koordynator dodaje opis ustaleń i decyzję. Raport oblicza wskaźnik bezpośrednio z aktywnej ankiety. Pojedyncze odpowiedzi pozostają w LimeSurvey.

[Instrukcja prowadzenia ewaluacji z przykładem trzech etapów](docs/evaluation.md)

## Raport z kampanii

Otwórz **Raport kampanii** w nawigacji wybranej kampanii. Raport zestawia trzy pomiary z wydarzeniami, zadaniami i kosztami. Możesz wydrukować go do PDF z przeglądarki lub pobrać zestawienie liczb w CSV. Wersję 0.3.0 można wgrać jako aktualizację 0.2.0 w menedżerze wtyczek. Aktualizacja zachowuje kampanie, karty i powiązania z ankietami.

1. Wpisz w kartach daty zamknięcia okresów działań. Do każdego etapu, w którym zebrano odpowiedzi, podłącz odrębną ankietę. Do obliczenia potrzebne są odczyt treści ankiety i odczyt odpowiedzi w LimeSurvey.
2. Zapisz jedną definicję dla trzech pomiarów. W przykładzie zbiórki wpisz nazwę „Znajomość adresu i godzin”, pierwszy warunek `PLACE=A2`, drugi `HOURS=H3`, filtr `ELIG=Y` i kod `DK`. W innej kampanii wybierz kody własnych pytań i odpowiedzi. Obsługiwane są listy jednokrotnego wyboru (radio i rozwijane), tak/nie oraz skala pięciopunktowa, w pytaniach bez szyfrowania. Pola i kody muszą odpowiadać treści pytania w każdej fali. W mianowniku pozostają wszystkie ukończone odpowiedzi spełniające filtr, również z pominięciem pytania lub „nie wiem”.
3. Wczytaj tygodniowy rejestr placówki. Możesz użyć pliku CSV z istniejącego pakietu PL, EN lub DE albo pobrać pusty wzór bezpośrednio z raportu. Nowe rekordy, korekty i pozycje identyczne z zapisanymi widać przed zatwierdzeniem. Podgląd jest ważny 15 minut. Rekordy spoza przesłanego pliku pozostają w kampanii.
4. Sprawdź przy każdej fali licznik, mianownik i różnicę względem ex ante. Przy kosztach widzisz kwoty znane oraz liczbę nierozliczonych wpisów. Uzupełnij w karcie etapu interpretację i decyzję. Przy późniejszym otwarciu wariant klucza i aktualne odpowiedzi mogą dać inny wynik. Wydrukuj lub pobierz zestawienie, które było podstawą decyzji.

## Powtórzenie kampanii w kolejnej edycji

W kampanii otwórz widok edycji, podaj nową nazwę i utwórz edycję. Na przykład gmina może przygotować „Zbiórkę elektroodpadów 2027” na podstawie planu z 2026 roku. Jeśli podasz datę startu, najwcześniejsza data wpisu lub karty etapu wypadnie w tym dniu. Wszystkie pozostałe terminy przesuną się o tę samą liczbę dni. Puste pole zachowuje daty planu. Po przesunięciu przejrzyj dni tygodnia, święta i godziny otwarcia.

Nowa edycja przejmuje cel kampanii, organizację, walutę, wydarzenia i zadania, osoby odpowiedzialne oraz kwoty planowane. Karty zachowują pytania ewaluacyjne, wskaźniki, kryteria i cele. Wspólna reguła obliczeń staje się pierwszą wersją reguły nowej edycji. Wszystkie wpisy znów mają status zaplanowanych. Koszty rzeczywiste, notatki o działaniach, wartości bazowe, źródła, ustalenia i decyzje uzupełniasz dla nowej edycji. Podłącz jej ankiety i wczytaj jej rejestr CSV. Poprzednią edycję możesz nadal otworzyć ze swoimi dotychczasowymi wynikami.

Porównanie zestawia odpowiadające sobie etapy obu edycji. Na przykład hipotetyczne wyniki ex post 55% i 60% oznaczają zmianę o 5 punktów procentowych, a 2,60 i 3,00 przyjęcia na dzień dają różnicę 0,40. Różnica ankietowa wymaga zgodnych reguł, osobnych źródeł i dostępu do odpowiedzi. Różnica wskaźnika z rejestru wymaga kompletnych wczytanych rekordów oraz dodatniego mianownika po obu stronach. Przy interpretacji sprawdź, czy porównywane grupy, placówki i miesiące są podobne.
