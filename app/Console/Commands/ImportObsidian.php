<?php

namespace App\Console\Commands;

use App\Models\Family;
use App\Models\Person;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Imports the Kekulé ancestor tables ("## Ahnenlisten" → "### Linie …") from the Obsidian master note.
 * Kekulé: father of n is 2n, mother is 2n+1. The last column ("Beruf / Links") goes verbatim into notes.
 * Every value becomes an unchecked primary data point.
 */
class ImportObsidian extends Command
{
    protected $signature = 'ahnen:import-obsidian {file : Pfad zu Ahnenforschung.md, oder - für die Standardeingabe}';

    protected $description = 'Ahnenlisten (Kekulé-Tabellen) aus der Obsidian-Notiz importieren';

    public function handle(): int
    {
        if (Person::exists()) {
            // Refuse instead of merging: a second run would duplicate people and could clobber notes written in the app.
            $this->error('Es gibt schon Personen. Import nur in eine leere Datenbank (php artisan migrate:fresh).');

            return self::FAILURE;
        }

        $file = $this->argument('file');
        // "-" reads stdin, so a server container can be fed without copying the note in first
        $lines = self::parse(file_get_contents($file === '-' ? 'php://stdin' : $file));

        DB::transaction(function () use ($lines) {
            foreach ($lines as $line => $rows) {
                $people = [];
                foreach ($rows as $n => $row) {
                    $a = self::personAttributes($n, $row);
                    $people[$n] = Person::create(Arr::only($a, ['sex', 'notes']));
                    $people[$n]->addFacts([
                        ['type' => 'given_name', 'value' => $a['given_name']],
                        ['type' => 'surname', 'value' => $a['surname']],
                        ['type' => 'birth', 'date' => $a['birth_date'], 'place' => $a['birth_place']],
                        ['type' => 'death', 'date' => $a['death_date'], 'place' => $a['death_place']],
                    ]);
                }
                foreach ($people as $n => $child) {
                    $father = $people[2 * $n] ?? null;
                    $mother = $people[2 * $n + 1] ?? null;
                    if (! $father && ! $mother) {
                        continue;
                    }
                    [$date, $place] = self::splitDatePlace($rows[2 * $n][3] ?? $rows[2 * $n + 1][3] ?? '');
                    $family = Family::firstOrCreate(['partner1_id' => $father?->id, 'partner2_id' => $mother?->id]);
                    if ($family->wasRecentlyCreated) {
                        $family->addFacts([['type' => 'marriage', 'date' => $date, 'place' => $place]]);
                    }
                    $child->update(['parent_family_id' => $family->id]);
                }
                $this->info("$line: ".count($people).' Personen');
            }
        });

        $this->info('Fertig: '.Person::count().' Personen, '.Family::count().' Familien.');

        return self::SUCCESS;
    }

    /** @return array<string, array<int, list<string>>> line name => kekulé nr => table cells */
    public static function parse(string $markdown): array
    {
        $section = preg_split('/^## Ahnenlisten\s*$/m', $markdown)[1] ?? '';
        $section = preg_split('/^## /m', $section)[0];
        $lines = [];
        $current = null;
        foreach (explode("\n", $section) as $text) {
            if (preg_match('/^### (.+)$/', $text, $m)) {
                $current = trim(preg_replace('/\(.*\)/', '', $m[1]));
            } elseif ($current && preg_match('/^\|\s*(\d+)\s*\|(.*)\|\s*$/', $text, $m)) {
                $lines[$current][(int) $m[1]] = array_map('trim', explode('|', $m[2]));
            }
        }

        return $lines;
    }

    public static function personAttributes(int $n, array $row): array
    {
        [$name, $birth, $death, , $extra] = array_pad($row, 5, '');
        $notes = [];
        if (preg_match('/\(([^)]*)\)/', $name, $m)) {
            $notes[] = "Name im Baum: $name";
            $name = trim(str_replace($m[0], '', $name));
        }
        $parts = preg_split('/\s+/', trim($name));
        $surname = count($parts) > 1 ? array_pop($parts) : null;
        [$birthDate, $birthPlace] = self::splitDatePlace($birth);
        [$deathDate, $deathPlace] = self::splitDatePlace($death);
        if ($extra !== '') {
            $notes[] = $extra;
        }

        return [
            'given_name' => implode(' ', $parts) ?: null,
            'surname' => $surname,
            'sex' => $n === 1 ? null : ($n % 2 === 0 ? 'm' : 'f'),
            'birth_date' => $birthDate,
            'birth_place' => $birthPlace,
            'death_date' => $deathDate,
            'death_place' => $deathPlace,
            'notes' => implode("\n\n", $notes) ?: null,
        ];
    }

    /** "01.02.1990 Musterstadt" → [date, place]; "Beispielburg" → [null, place]; anything messier stays whole in date. */
    public static function splitDatePlace(string $s): array
    {
        $s = trim($s);
        if ($s === '') {
            return [null, null];
        }
        if (! preg_match('/\b\d{4}\b/', $s)) {
            return [null, $s];
        }
        if (preg_match('/^(.*?\b\d{4}\b(?:\s*\(\?\))?)\s+(\p{L}[^;,]*)$/u', $s, $m)) {
            return [$m[1], $m[2]];
        }

        return [$s, null];
    }
}
