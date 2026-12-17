# TODO

Bekannte Lücken, bewusst noch nicht gebaut.

## Gesamtansicht (Stammbaum)

- **Vorfahren eingeheirateter Partner** landen zwischen den Paaren der direkten Linie und schieben sie auseinander;
  ihre (gestrichelten) Linien kreuzen dann deren Balken. Sauberer wäre, sie außen neben das Paar zu stellen.
- **Ahnenschwund in Nebenlinien:** Vorfahren erscheinen beim zweiten Vorkommen nur als Verweis-Karte; wer in den
  Nebenlinien doppelt vorkommt (z. B. Cousin-Ehe zweier Nebenlinien), wird aber weiter zweimal voll gezeichnet.
- **Unverbundene Personen:** Wer an keiner Linie hängt (z. B. ein kinderloses Geschwister eines eingeheirateten
  Partners), wird als eigener Baum neben die anderen gestellt.
- **Klappzustand** wird nicht gespeichert; nach Neuladen oder Drehen (`o`) ist wieder alles eingeklappt.
- **Klappen ist nicht animiert**, die Karten springen an ihre neue Stelle.
- **Mausrad vs. Trackpad** wird heuristisch erkannt und kann bei manchen Trackpads danebenliegen.
  Abhilfe wäre ein Schalter.
- Pinch-Zoom ist auf echten Touch-Geräten nicht getestet.

## Ahnentafel

- Kennt keine Nebenlinien; Geschwister stehen nur im Panel rechts.
- Könnte auf das Stammbaum-Layout der Gesamtansicht umgestellt werden (dann mit Aufklappen).

## Datenpunkte & Quellen

- Panel verlinkt eine Seite ohne eigenen Link auf ihre Verwaltungsseite, nicht auf den Link des Buchs.
- „Verknüpfen“ in einer Quelle sucht nur im Wert des Datenpunkts, nicht im Namen der Person.
- Die Liste der Personen zeigt den Beleg-Status nicht.
- Datenpunkte werden nur in der Verwaltung bearbeitet, nicht im Panel des Stammbaums.
- Orte sind Freitext, keine eigenen Einträge: „wer wohnte wann unter derselben Adresse“ geht noch nicht.
- Adressbücher werden Eintrag für Eintrag erfasst; eine Schnellerfassung (ein Jahrgang, mehrere Personen) fehlt.

## Import aus Obsidian

- Scans (`[[…jpg]]`) werden nicht hochgeladen, nur ihre Namen stehen in der Beschreibung der Quelle; eine Quelle hat
  zudem nur eine Datei (Heiratseinträge haben oft zwei Seiten).
- Der Beleg-Status der Eltern-Beziehung („(✓ Belegt)“ hinter den Eltern) wird angezeigt, aber nicht gespeichert.
- Kinder aus `**Kinder:**` werden nicht verknüpft; das passiert beim Import des Kindes über dessen Eltern.
- Personen werden nur über den genauen Namen gefunden (Klüppel ≠ Klaeppel); Varianten aus Datenpunkten zählen nicht.

## Daten

- In der Datenbank gibt es noch keine Geschwister/Nebenlinien. Kandidaten aus den Notizen:
  Heinrich Viska (* 13.01.1889 Köln-Ehrenfeld) und Josef Friedrich Visca (1891/92), vermutlich Brüder von Artur.
- GEDCOM-Import für die übrigen Personen aus Ancestry (braucht die Exportdatei).
