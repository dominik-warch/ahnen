# Ahnen

Eigene Genealogie-App: Laravel 13 + Filament 5 (Verwaltung unter `/admin`) und eine schnelle Ahnentafel unter `/`.

## Start

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan make:filament-user
php artisan ahnen:import-obsidian "/pfad/zu/Ahnenforschung.md"
php artisan serve --port=8010
```

## Datenmodell

- `people`: Personen. Datumsfelder sind **Freitext**, weil Genealogie-Daten unscharf sind („nach 09/1916 (?)“).
  `notes` ist Markdown; `[[Wikilinks]]` öffnen die Notiz in Obsidian (Vault: `OBSIDIAN_VAULT` in `.env`).
- `families`: zwei Partner. Kinder hängen über `people.parent_family_id` an ihrer Herkunftsfamilie.
- `facts`: **Datenpunkte** einer Person oder Familie, Arten in `app/FactType.php`. Jeder hat **Wert, Datum und Ort**,
  alle Freitext und optional („um 1890“, „1885–1890“, „nach 09/1916 (?)“).
  - **Ereignisse** (Geburt, Taufe, Tod, Beerdigung, Heirat …) sind Datum + Ort; mehrere Einträge sind **Varianten**
    (abweichende Urkunden), einer ist der **Hauptwert**.
  - **Zeitleisten** (Beruf, Wohnort/Adresse, Konfession, Titel, Erwähnung …) ändern sich im Leben: mehrere Einträge
    werden nach Jahr sortiert angezeigt, z. B. je Adressbuch-Jahrgang ein Beruf und eine Adresse.
  - Namen und Werte wie Taufpaten: mehrere Einträge sind Varianten (Schreibweisen).
  - Jeder Datenpunkt hat einen **Beleg-Status**: Belegt ✓, Indiz ~, Ungeprüft ?, Widerlegt ✕.
  - Die alten Spalten (`people.surname`, `birth_date`, `families.marriage_date` …) sind nur noch ein Cache des
    Hauptwerts, damit Listen sortieren/suchen können. Sie werden beim Speichern eines Datenpunkts aktualisiert.
- `sources`: **Quellen** mit Titel, Beschreibung, Link und optional Datei (PDF/Bild, privat unter
  `storage/app/private/sources`, nur eingeloggt abrufbar). Quellen lassen sich **verschachteln** („Gehört zu“):
  Adressbuch Köln 1890 › S. 412, Archiv › Register › Eintrag. Datenpunkte verweisen meist auf die unterste Ebene
  (die Seite); die übergeordnete Quelle zeigt ihre Seiten samt der Personen darauf und legt neue Seiten an
  („Unterquelle anlegen“). Eine Quelle kann beliebig viele Datenpunkte belegen, auch über mehrere Personen hinweg:
  in der Person beim Datenpunkt wählen oder in der Quelle „Verknüpfen“.

## Import

`ahnen:import-obsidian` liest die Kekulé-Tabellen unter „## Ahnenlisten“ (Vater von n = 2n, Mutter = 2n+1).
Die Spalte „Beruf / Links“ wird unverändert in die Notizen übernommen. Läuft nur in eine leere Datenbank.

## Ansichten

- **Ahnentafel**: 4 Generationen ab der gewählten Person.
- **Gesamt**: alle Ahnenlinien als Stammbaum auf einer Leinwand; Eltern stehen als Paar beim Kind, jeder Ast lässt sich mit dem runden Knopf an der Karte zu- und aufklappen. Der eckige Knopf unter einem Elternpaar zeigt die Geschwister samt Partnern und Nachkommen (Nebenlinien). Startet eingeklappt; „Alle ausklappen“/„Alle einklappen“ unten links. Ziehen = bewegen, Mausrad/Pinch = zoomen,
  Trackpad-Scrollen = bewegen. Weit herausgezoomt zeigt sie nur noch Nachnamen.
- Beide Ansichten gibt es **horizontal** (Vorfahren rechts) und **vertikal** (Vorfahren oben); Umschalter ↔/↕ oben
  oder `o`. Die Wahl merkt sich der Browser.

## Tastatur

`/` suchen · `→` Vater · `⇧→` Mutter · `←` Kind · `e` Notiz bearbeiten · `Strg+Enter` speichern · `Esc` abbrechen ·
`g` Ansicht wechseln · `o` drehen (vertikal: `↑` Vater, `↓` Kind) · in „Gesamt“: `0` alles zeigen, `+`/`-` zoomen

Die Datenbank (`database/database.sqlite`) enthält Daten lebender Personen und ist bewusst nicht im Git.

Bekannte Lücken und offene Punkte stehen in [TODO.md](TODO.md).
