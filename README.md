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

**Zugang:** Konten gibt es nur über die Konsole (`php artisan make:filament-user`). Es gibt keine Selbstregistrierung,
kein „Passwort vergessen“ und keine Benutzerverwaltung in der Oberfläche; jedes Konto darf alles. Passwort ändern oder
Konto löschen ebenfalls auf der Konsole, z. B. mit `php artisan tinker`.

## Betrieb (Docker)

CI (`.github/workflows/`): `tests` (PHPUnit), `linter` (Pint) und `docker` (Image nach
`ghcr.io/<owner>/<repo>` mit den Tags `main`, `<kurz-sha>` und bei `v1.2.3`-Tags die Version). Das Image enthält
nur Code; Datenbank und hochgeladene Quelldateien liegen im Volume `ahnen-data` auf dem Server.

Auf dem Server (hinter einem Reverse-Proxy mit TLS, der auf Port 8080 weiterleitet):

```bash
cp .env.docker.example .env        # APP_URL, AHNEN_IMAGE=ghcr.io/<owner>/ahnen:main eintragen
docker compose run --rm app php artisan key:generate --show   # Ausgabe als APP_KEY in .env
docker compose pull && docker compose up -d
docker compose exec app php artisan make:filament-user        # eigenes Konto anlegen
docker compose exec -T app php artisan ahnen:import-obsidian - < "Ahnenforschung.md"   # optional, nur in leere DB
```

Update: `docker compose pull && docker compose up -d` (Migrationen laufen beim Start).
Backup: das Volume sichern, z. B.
`docker compose exec app sqlite3 storage/database/database.sqlite ".backup storage/backup.sqlite"` und dann
`storage/backup.sqlite` sowie `storage/app/private/sources` vom Volume kopieren.

Die lokale Entwicklungs-DB **nicht** hochkopieren: sie enthält Test-Konten. Online lieber frisch importieren.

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

## Import einzelner Personen-Notizen

Verwaltung → **Import aus Obsidian**: eine Notiz aus `Ahnenforschung/Personen/*.md` hochladen. Gespeichert wird erst
mit „Übernehmen“. Vorher zeigt die Seite:

- **Person**: zugeordnet über den Namen (bei Namensgleichheit das Geburtsjahr) oder „Neue Person anlegen“.
- **Eltern**: aus `**Eltern:**`; als Elternfamilie verknüpft wird nur, wenn beide gefunden wurden (sonst selbst wählen).
  Eine bestehende Elternfamilie mit diesen Eltern bleibt.
- **Datenpunkte**: jede Zeile `- [x] **Art** · Wert · Datum · Ort · Status` als Tabellenzeile zum An-/Abhaken und
  Korrigieren; vorausgewählt ist, was in der Notiz angehakt ist. Optional ersetzen sie ungeprüfte Einträge ohne
  Quelle derselben Art (z. B. aus der Ahnenliste). Derselbe Datenpunkt ein zweites Mal bekommt nur die Quellen dazu.
- **Quellen**: `Quelle: A › B › C · [Link](…) · [[scan.jpg]]` wird Ebene für Ebene wiederverwendet (gleicher Titel
  unter gleicher übergeordneter Quelle) oder angelegt; Link und Scan-Namen landen an der untersten Ebene.
  „neu:“ in der Tabelle heißt: wird angelegt.
- **Familien**: `## Familie: ⚭ [[…]]` mit Heirat, Trauzeugen …; die Familie wird gefunden oder angelegt.
- **Notizen**: „Kurz“, „Offen“ und ein Link zurück zur Obsidian-Notiz.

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
