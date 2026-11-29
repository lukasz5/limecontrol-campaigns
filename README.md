# LimeControl Campaigns

Planer kampanii społecznych dla gmin i organizacji pozarządowych. Wersja 0.1.0 jest osobną wtyczką do LimeSurvey Community Edition. Koordynator może rozpocząć pracę od terminu pierwszego wydarzenia, zanim powstanie ankieta. Interfejs jest dostępny po polsku, angielsku i niemiecku. [English guide](README.en.md)

## Instalacja

1. W administracji LimeSurvey otwórz menedżer wtyczek, wgraj `LimeControlCampaigns-0.1.0.zip`, zainstaluj i aktywuj **LimeControlCampaigns**. Wtyczkę można zainstalować obok LimeControl Elections.
2. Na koncie koordynatora nadaj globalne uprawnienie **LimeControl Campaigns** w kolumnie tworzenia. Superadministrator posiada to uprawnienie domyślnie. Otwórz **LimeControl Campaigns** w globalnym menu administracyjnym.
3. Utwórz kampanię. Wpisz nazwę, opcjonalnie organizację i cel, a następnie wybierz walutę. Waluta obowiązuje całą kampanię. Właściciel prowadzi własne kampanie ze swojego konta. Przypisanie osoby odpowiedzialnej do zadania służy organizacji pracy.

## Pierwsza kampania

Na przykład gmina planująca zbiórkę elektroodpadów może wpisać dyżur informacyjny wraz z datą, godziną miejscową i adresem punktu. Następnie tworzy zadanie przygotowania komunikatu, przypisuje wykonawcę i termin. Miesięczny kalendarz pokazuje wydarzenia w dniach ich trwania i zadania w dniu upływu terminu. Kliknięcie pozycji prowadzi do jej szczegółów w agendzie.

Przy każdym wpisie podaj planowaną kwotę, a po rozliczeniu koszt rzeczywisty. Puste pole oznacza oczekiwanie na koszt. Zero oznacza potwierdzoną realizację bez wydatków. Budżet sumuje wszystkie pozycje niezależnie od statusu, w tym rzeczywiste koszty odwołanego wydarzenia. Różnica między planem a wykonaniem pojawia się po uzupełnieniu wszystkich kwot rzeczywistych. Korektę planu lub kosztu wpisz w istniejącej pozycji.

## Późniejsze podłączenie ankiety

Otwórz kampanię i rozwiń wybraną kartę ewaluacji. Możesz podać termin, pytanie ewaluacyjne, wskaźnik z jednostką, wartość bazową i docelową, źródło, kryteria, ustalenia oraz decyzję. Na każdej karcie można wskazać jedną istniejącą ankietę, także w przygotowaniu. Ankiety tworzy się lub importuje w LimeSurvey. Po podłączeniu można przejść prosto do panelu ankiety.

Na liście widać ankiety dostępne dla koordynatora z prawem odczytu treści. Odłączenie lub usunięcie ankiety z poziomu aktywnej instalacji LimeSurvey zachowuje wpisy planera i kartę etapu. W tej wersji ustalenia z badań wpisuje koordynator. Dane odpowiedzi pozostają w LimeSurvey.

[Instrukcja prowadzenia ewaluacji z przykładem trzech etapów](docs/evaluation.md)
