<?php

namespace App;

/**
 * Reads one person note from the Obsidian vault (Ahnenforschung/Personen/*.md):
 *
 *     # Franz Joseph Visca (1858)
 *     **Kekulé:** Dominik 16
 *     **Kurz:** …
 *     **Eltern:** [[Vater (1812)]] (✓ Belegt) ⚭ [[Mutter (1822)]] (~ Indiz)
 *     **Partner:** [[Partnerin (1863)]]
 *     **Kinder:** [[Kind (1885)]], [[Kind (1887)]]           (all marriages in one line)
 *     ## Datenpunkte
 *     - [x] **Art** · Wert · Datum · Ort · ✓ Belegt          (empty fields are left out)
 *         - Quelle: Archiv › Register › Nr. 496 · [Link](https://…) · [[scan.jpg]]
 *         - Anmerkung: …
 *     ## Familie: ⚭ [[Partnerin (1863)]]
 *     - [x] **Heirat** · · 15.05.1884 · Köln · ✓ Belegt
 *     ## Offen
 *     - …
 */
final class ObsidianPersonNote
{
    /** A date-like field: "15.05.1884", "um 1890", "nach 30.09.1916", "1885–1890", "2001/2003", "zwischen 09.08.1891 und 08.08.1892". */
    private const DATE = '/^(?:(?:um|ca\.?|vor|nach|etwa|ab|bis|zwischen)\s+)?(?:\d{1,2}\.\s?){0,2}(?:\d{1,2}\/)?\d{4}(?:\/\d{2,4})?(?:\s*\(\?\))?(?:\s*(?:–|-|und|bis)\s*(?:\d{1,2}\.\s?){0,2}\d{4})?(?:\s*\(\?\))?\??$/u';

    private const WIKILINK = '/\[\[([^\]|#]+)(?:[#|][^\]]*)?\]\](?:\s*\(([^)]*)\))?/u';

    /**
     * @return array{
     *     title: ?string, name: ?string, kekule: ?int, short: ?string, open: list<string>,
     *     parents: list<array{link: string, status: ?string}>, partners: list<string>, children: list<string>,
     *     facts: list<array<string, mixed>>, families: list<array{partner: ?string, facts: list<array<string, mixed>>}>
     * }
     */
    public static function parse(string $markdown): array
    {
        $note = ['title' => null, 'name' => null, 'kekule' => null, 'short' => null, 'open' => [],
            'parents' => [], 'partners' => [], 'children' => [], 'facts' => [], 'families' => []];
        $section = 'header';
        $pending = null; // the data point that following "Quelle:" / "Anmerkung:" lines belong to
        $flush = function () use (&$pending, &$note, &$section): void {
            if ($pending !== null) {
                $section === 'family'
                    ? $note['families'][array_key_last($note['families'])]['facts'][] = $pending
                    : $note['facts'][] = $pending;
            }
            $pending = null;
        };

        foreach (preg_split('/\R/u', $markdown) as $line) {
            $text = rtrim($line);
            if (preg_match('/^# (.+)$/u', $text, $m) && $note['title'] === null) {
                $note['title'] = trim($m[1]);
                $note['name'] = self::linkName($note['title'])['name'];
            } elseif (preg_match('/^## (.+)$/u', $text, $m)) {
                $flush();
                $heading = trim($m[1]);
                if (str_starts_with($heading, 'Familie')) {
                    $section = 'family';
                    $note['families'][] = ['partner' => self::links($heading)[0]['link'] ?? null, 'facts' => []];
                } else {
                    $section = match ($heading) {
                        'Datenpunkte' => 'facts',
                        'Offen' => 'open',
                        default => 'other',
                    };
                }
            } elseif ($section === 'header' && preg_match('/^\*\*([^*]+):\*\*\s*(.*)$/u', $text, $m)) {
                match ($m[1]) {
                    'Kekulé' => $note['kekule'] = preg_match('/\d+/', $m[2], $n) ? (int) $n[0] : null,
                    'Kurz' => $note['short'] = trim($m[2]) ?: null,
                    'Eltern' => $note['parents'] = self::links($m[2]),
                    'Partner' => $note['partners'] = array_column(self::links($m[2]), 'link'),
                    'Kinder' => $note['children'] = array_column(self::links($m[2]), 'link'),
                    default => null,
                };
            } elseif (in_array($section, ['facts', 'family'], true) && preg_match('/^- \[([ xX])\] \*\*([^*]+)\*\*(?: · (.*))?$/u', $text, $m)) {
                $flush();
                $pending = self::fact($m[1] !== ' ', trim($m[2]), $m[3] ?? '', forFamily: $section === 'family');
            } elseif ($pending !== null && preg_match('/^\s+- Quelle: (.+)$/u', $text, $m)) {
                $pending['sources'][] = self::source($m[1]);
            } elseif ($pending !== null && preg_match('/^\s+- Anmerkung: (.+)$/u', $text, $m)) {
                $pending['note'] = trim(($pending['note'] ?? '').' '.trim($m[1]));
            } elseif ($section === 'open' && preg_match('/^- (.+)$/u', $text, $m)) {
                $note['open'][] = trim($m[1]);
            }
        }
        $flush();

        return $note;
    }

    /** "Maria Gertrud Job (1863)" → name and the hint in brackets ("1863", "um 1812", "o. J."). */
    public static function linkName(string $link): array
    {
        preg_match('/^(.*?)\s*(?:\(([^)]*)\))?$/u', trim($link), $m);

        return ['name' => trim($m[1]), 'hint' => isset($m[2]) && $m[2] !== 'o. J.' ? $m[2] : null];
    }

    /** "✓ Belegt" → proven … ; null when the text is no status. */
    public static function status(string $text): ?string
    {
        return match (true) {
            str_contains($text, 'Belegt') => FactStatus::Proven->value,
            str_contains($text, 'Indiz') => FactStatus::Hint->value,
            str_contains($text, 'Ungeprüft') => FactStatus::Unchecked->value,
            str_contains($text, 'Widerlegt') => FactStatus::Disproven->value,
            default => null,
        };
    }

    /** @return list<array{link: string, status: ?string}> */
    private static function links(string $text): array
    {
        preg_match_all(self::WIKILINK, $text, $all, PREG_SET_ORDER);

        return array_map(fn (array $m): array => ['link' => trim($m[1]), 'status' => isset($m[2]) ? self::status($m[2]) : null], $all);
    }

    /** @return array<string, mixed> */
    private static function fact(bool $checked, string $label, string $rest, bool $forFamily): array
    {
        $parts = $rest === '' ? [] : array_map('trim', explode(' · ', $rest));
        $status = $parts && self::status(end($parts)) ? self::status(array_pop($parts)) : null;
        $parts = array_values(array_filter($parts, fn (string $p): bool => $p !== ''));
        $type = array_search($label, FactType::options($forFamily), true) ?: null;

        $dateAt = null;
        foreach ($parts as $i => $part) {
            if (preg_match(self::DATE, $part)) {
                $dateAt = $i;
                break;
            }
        }
        if ($dateAt !== null) {
            [$value, $date, $place] = [array_slice($parts, 0, $dateAt), $parts[$dateAt], array_slice($parts, $dateAt + 1)];
        } elseif (count($parts) === 1) {
            // a lone field of an event ("Geburt · Köln") is its place, otherwise it is the value
            $isEvent = $type && FactType::from($type)->isEvent();
            [$value, $date, $place] = $isEvent ? [[], null, $parts] : [$parts, null, []];
        } else {
            [$value, $date, $place] = [array_slice($parts, 0, -1), null, array_slice($parts, -1)];
        }

        return [
            'checked' => $checked,
            'label' => $label,
            'type' => $type,
            'value' => implode(' · ', $value) ?: null,
            'date' => $date,
            'place' => implode(' · ', $place) ?: null,
            'status' => $status ?? FactStatus::Unchecked->value,
            'sources' => [],
            'note' => null,
        ];
    }

    /** "Archiv › Register › Nr. 496 · [Link](url) · [[scan.jpg]]" @return array{path: list<string>, url: ?string, files: list<string>} */
    private static function source(string $text): array
    {
        $parts = array_map('trim', explode(' · ', $text));
        $source = ['path' => array_values(array_filter(array_map('trim', explode(' › ', array_shift($parts))))), 'url' => null, 'files' => []];
        foreach ($parts as $part) {
            if (preg_match('/^\[[^\]]*\]\((\S+)\)$/u', $part, $m)) {
                $source['url'] ??= $m[1];
            } elseif (preg_match('/^\[\[([^\]|]+)/u', $part, $m)) {
                $source['files'][] = trim($m[1]);
            }
        }

        return $source;
    }
}
