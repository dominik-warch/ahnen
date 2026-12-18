# TODO

Bekannte Lücken, bewusst noch nicht gebaut.

## Gesamtansicht (Stammbaum)

- **Vorfahren eingeheirateter Partner** landen zwischen den Paaren der direkten Linie und schieben sie auseinander;
  ihre (gestrichelten) Linien kreuzen dann deren Balken. Sauberer wäre, sie außen neben das Paar zu stellen.
- **Ahnenschwund in Nebenlinien:** Vorfahren erscheinen beim zweiten Vorkommen nur als Verweis-Karte; wer in den
  Nebenlinien doppelt vorkommt (z. B. Cousin-Ehe zweier Nebenlinien), wird aber weiter zweimal voll gezeichnet.
- **Unverbundene Personen:** Wer an keiner Linie hängt (z. B. ein kinderloses Geschwister eines eingeheirateten
  Partners), steht als eigener Baum ohne Linie neben dem Hauptbaum, in der Generation seiner Lebenszeit (ohne Jahr:
  ganz unten). Ist nur ein Sterbejahr bekannt, wird geschätzt (± eine Generation).
- Pinch-Zoom ist auf echten Touch-Geräten nicht getestet.

## Ahnentafel

- Kennt keine Nebenlinien; Geschwister stehen nur im Panel rechts.
- Könnte auf das Stammbaum-Layout der Gesamtansicht umgestellt werden (dann mit Aufklappen).

## Datenpunkte & Quellen

- Im Panel des Stammbaums angelegte Quellen haben nur einen Titel (und ggf. eine übergeordnete Quelle); Link,
  Beschreibung und Datei kommen in der Verwaltung dazu.
- Orte sind Freitext, keine eigenen Einträge: „wer wohnte wann unter derselben Adresse“ geht noch nicht.
- Adressbücher werden Eintrag für Eintrag erfasst; eine Schnellerfassung (ein Jahrgang, mehrere Personen) fehlt.

## Import aus Obsidian

- Scans (`[[…jpg]]`) werden nicht hochgeladen, nur ihre Namen stehen in der Beschreibung der Quelle; eine Quelle hat
  zudem nur eine Datei (Heiratseinträge haben oft zwei Seiten).
- Kinder aus `**Kinder:**` werden nur verknüpft, wenn sie schon in der Datenbank sind und noch keine Eltern haben; bei
  mehreren Ehen muss der andere Elternteil von Hand gewählt werden (die Notiz sagt nicht, welches Kind aus welcher).
- Ähnliche Schreibweisen (Kleppel → Klüppel, höchstens zwei Buchstaben Unterschied) werden nur vorgeschlagen, wenn die
  Notiz ein passendes Jahr nennt, und nie angehakt. Stärker abweichende Varianten (Henricus → Heinrich) findet der
  Import erst, wenn sie als Datenpunkt gespeichert sind.

## Daten

- In der Datenbank gibt es noch keine Geschwister/Nebenlinien. Kandidaten aus den Notizen:
  Heinrich Viska (* 13.01.1889 Köln-Ehrenfeld) und Josef Friedrich Visca (1891/92), vermutlich Brüder von Artur.
- GEDCOM-Import für die übrigen Personen aus Ancestry (braucht die Exportdatei).
