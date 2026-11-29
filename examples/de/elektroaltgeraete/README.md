# LimeControl Campaigns · Kommunale Sammlung von Elektroaltgeräten

Mit diesen Materialien kann eine Gemeinde oder eine gemeinnützige Organisation zwei Fragen untersuchen. Wissen nach der Kampagne mehr Einwohnerinnen und Einwohner, wo und wann sie Altgeräte abgeben können? Verzeichnet die Sammelstelle mehr Anlieferungen pro Öffnungstag? Die Beispielgemeinde ist eine fiktive polnische Gemeinde. Adresse, Maßnahmen, Kosten und Ergebnisse sind frei erfunden. Alle Kosten sind in polnischen Złoty (PLN) angegeben.

| Datei | Verwendung |
| --- | --- |
| [Einseitiger Bericht](bericht.pdf) | Ergebnisse und Entscheidung über eine Folgekampagne aus Sicht der Kampagnenleitung. |
| [Leeres Register](register-vorlage.csv) · [Ausgefülltes Beispiel](register-beispiel.csv) | Vorlage für die eigene Sammelstelle und neun Wochen Beispieldaten zum Nachrechnen. |
| [Befragung vor der Kampagne](elektroaltgeraete-vorher.lss) · [Befragung nach der Kampagne](elektroaltgeraete-nachher.lss) | Beide Befragungen einzeln in LimeSurvey importieren. Der Bericht zeigt, wie sich die Ergebnisse von zwei Befragungen darstellen lassen. |

## Messzeiträume

Die Kampagne lief vom **31. August bis zum 6. September 2026**. Die Sammelstelle verglich vier volle Wochen vor der Kampagne (3. bis 30. August) mit fünf vollen Wochen danach (7. September bis 11. Oktober). Die Kampagnenwoche blieb bei diesem Vergleich außen vor. Die beiden Befragungen fanden in kürzeren Zeiträumen statt, und zwar vom **24. bis 30. August** und vom **7. bis 13. September**.

## Das Register der Sammelstelle führen

Importieren Sie die CSV-Datei in ein Tabellenkalkulationsprogramm. Wählen Sie UTF-8 als Zeichensatz und das **Semikolon** als Trennzeichen. Beide Dateien enthalten die UTF-8-Kennung (BOM), damit Tabellenprogramme Umlaute korrekt erkennen. Behalten Sie die Spaltennamen bei. Jede Zeile steht für eine Sammelstelle und eine Woche von Montag bis Sonntag.

| Spalte | Eintrag |
| --- | --- |
| `sammelstelle_id` | Eine feste Kennung für den Standort. Die kommunale Sammelstelle im Beispiel hat die Kennung `PSZOK01`. |
| `wochenbeginn` | Das Datum des Montags im Format JJJJ-MM-TT. Kennung und Datum identifizieren einen Eintrag eindeutig. Korrigieren Sie bei Bedarf die vorhandene Zeile. |
| `zeitraum` | Je nach vereinbartem Vergleichszeitraum `vorher` oder `nachher` eintragen. |
| `oeffnungstage` | Anzahl der Tage, an denen die Sammelstelle in dieser Woche tatsächlich geöffnet war, von 0 bis 7. |
| `anlieferungen` | Anzahl der Anlieferungen als ganze Zahl ab null. Wer bei einem Besuch mehrere Geräte abgibt, zählt einmal. Derselbe Haushalt kann mehrmals kommen. |
| `anmerkungen` | Bei Bedarf betriebliche Besonderheiten festhalten, etwa geänderte Öffnungszeiten, eine defekte Waage oder eine weitere Sammelaktion. Personenbezogene Angaben gehören nicht ins Register. |

**Null und fehlende Angaben.** War die Sammelstelle geöffnet und hat niemand Geräte abgegeben, tragen Sie die tatsächliche Zahl der Öffnungstage und null Anlieferungen ein. War sie die ganze Woche geschlossen, tragen Sie in beide Felder eine Null ein. Lassen Sie unbekannte Werte leer und vermerken Sie den Grund. Prüfen Sie, ob innerhalb eines Messzeitraums Wochen fehlen oder eine Standort-Wochen-Kombination doppelt vorkommt. Klären Sie auch Anlieferungen bei null Öffnungstagen. Geben Sie bei einer Teilauswertung an, für welche Wochen oder Standorte Werte fehlen. Berücksichtigen Sie nur Zeilen, in denen beide Werte bekannt sind. Beträgt die Summe der Öffnungstage null, lässt sich keine Rate berechnen.

**Anlieferungen pro Öffnungstag.** Teilen Sie für jeden Zeitraum die Gesamtzahl der Anlieferungen durch die Gesamtzahl der Öffnungstage. So zählt bei unterschiedlichen Wochenplänen jeder Öffnungstag gleich viel. Die Sammelstelle war gewöhnlich dienstags, donnerstags und samstags geöffnet. In der Woche ab dem 10. August öffnete sie am Mittwoch, dem 12. August, anstelle von Samstag, dem 15. August. Vor der Kampagne gab es 24 Anlieferungen an 12 Öffnungstagen (**2,0 pro Tag**), danach 39 an 15 Öffnungstagen (**2,6 pro Tag**). Das Ziel lag bei mindestens **2,5 pro Tag**.

## Beide Befragungen durchführen

1. Importieren Sie die beiden LSS-Dateien in der LimeSurvey-Verwaltung als separate Umfragen. Notieren Sie die Umfrage-IDs und öffnen Sie beide Vorschauen. Passen Sie für den Einsatz vor Ort den Gemeindenamen, die Termine, die Hinweise und sämtliche Antwortoptionen zu Adresse und Öffnungszeiten in beiden Umfragen an. Stimmen Sie die richtigen Antworten mit der Sammelstelle ab. Prüfen Sie die anonyme Erfassung, die deaktivierte Speicherung von IP-Adressen, verweisenden Webseiten und Zeitstempeln sowie den Ablauf für Personen außerhalb der Zielgruppe. Aktivieren Sie jede Umfrage für den vorgesehenen Zeitraum.
2. Gewinnen Sie für jede Befragung eine eigene Stichprobe volljähriger Einwohnerinnen und Einwohner. Nutzen Sie in beiden Erhebungen dieselben Orte, Wochentage, Uhrzeiten, Einladungstexte und Befragungsformen. Sprechen Sie auch Menschen außerhalb der Sammelstelle an, damit Personen teilnehmen können, die sie bisher nie genutzt haben. Dokumentieren Sie die Bedingungen der Ansprache und die Zahl der Befragten. Halten Sie die richtige Adresse und die Öffnungszeiten aus Einladung und Teilnahmehinweisen heraus. Werten Sie die beiden Stichproben unabhängig voneinander aus.
3. Exportieren Sie für jede Umfrage die **abgeschlossenen Antworten mit Antwortcodes**. Berücksichtigen Sie nur Personen mit bestätigter Teilnahmeberechtigung (`ELIG=Y`). Wer die Eingangsfrage verneint oder keine Angabe machen möchte, kann einen verkürzten Fragebogen abschließen. Schließen Sie solche Fälle aus der Berechnung aus. Zählen Sie eine Person als informiert, wenn sie beide Fragen richtig beantwortet hat (`PLACE=A2` und `HOURS=H3`). Der Lösungsschlüssel für die Auswertung lautet **Przemysłowa 8**, dienstags, donnerstags und samstags, **09:00–15:00 Uhr**.
4. Teilen Sie die Zahl der Personen mit zwei richtigen Antworten durch **alle abgeschlossenen Fragebögen der Teilnahmeberechtigten** derselben Erhebung. „Weiß ich nicht“ (`DK`) und leere Antworten bleiben im Nenner. Weisen Sie getrennt aus, wie viele Befragte bei mindestens einer der beiden Fragen `DK` gewählt und wie viele mindestens eine Frage offengelassen haben, jeweils in Prozent. Eine Person kann zu beiden Gruppen gehören. Die freiwillige Zusatzfrage `SEEN` erfasst in der zweiten Befragung, ob jemand in den letzten vier Wochen Informationen zur Kampagne wahrgenommen hat. Sie wird gesondert ausgewertet.

## Ergebnisse einordnen

| Quelle | Vorher oder geplant | Nachher oder umgesetzt |
| --- | --- | --- |
| Wochenregister der Sammelstelle, CSV | 2,0 Anlieferungen pro Öffnungstag. Ziel ≥2,5 | 2,6 Anlieferungen pro Öffnungstag |
| Fiktive Befragungsergebnisse, beide Antworten richtig | 42 von 100 Teilnahmeberechtigten (42 %). Ziel ≥60 % | 55 von 100 (55 %), Anstieg um 13 Prozentpunkte |
| Maßnahmenplan der Kampagnenleitung | 4 betreute Informationstermine und 2 öffentliche Mitteilungen | Alle 6 Maßnahmen umgesetzt |
| Kostenübersicht der Kampagnenleitung | 2.400 PLN eingeplant | 2.280 PLN ausgegeben, das entspricht 95 % des Budgets |

Die Informationstermine wurden unabhängig von den Öffnungstagen der Sammelstelle organisiert. Beim Wissen über Adresse und Öffnungszeiten fehlten nach der Kampagne noch 5 Prozentpunkte zum Ziel. Der Beispielbericht empfiehlt, die Nachricht mit Adresse und Öffnungszeiten zu wiederholen und vor einer Budgeterhöhung die Anlieferungen mit denselben Wochen des Vorjahres zu vergleichen.

Die Befragungen beschreiben das Wissen der Teilnehmenden. Inwieweit sich die Ergebnisse auf die Bevölkerung übertragen lassen, hängt von der Auswahl der Befragten ab. Jahreszeit, geänderte Öffnungszeiten und andere Sammelaktionen können die Zahl der Anlieferungen ebenfalls beeinflussen. Wer den Anteil der Kampagne an der Veränderung abschätzen möchte, sollte bereits vor dem Start einen geeigneten Vergleich einplanen.
