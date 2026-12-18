<?php

namespace App;

use App\Models\Fact;
use App\Models\Family;
use App\Models\Person;
use App\Models\Source;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Takes over the data points of one parsed Obsidian person note (ObsidianPersonNote) that the user
 * ticked: matches or creates the person, links parents, children and partner families, and reuses or creates
 * each source along its path (Archiv › Register › Eintrag), matched by title below the same parent.
 */
class ObsidianPersonImporter
{
    /** @return array<int, string> person id => "Name (* Geburt)", for selects */
    public static function personOptions(): array
    {
        return Person::orderBy('surname')->orderBy('given_name')->get()
            ->mapWithKeys(fn (Person $p): array => [$p->id => self::personLabel($p)])
            ->all();
    }

    /** "Heinrich Klüppel (* 03.04.1797)" */
    public static function personLabel(Person $person): string
    {
        return $person->name.($person->birth_date ? " (* {$person->birth_date})" : '');
    }

    /**
     * "Maria Gertrud Job (1863)" → the person with that name, preferring one whose birth matches the year.
     * A stored spelling ("Klaeppel" as a variant of Klüppel) only counts when nobody has it as their primary name.
     */
    public static function suggestPersonId(?string $link): ?int
    {
        if (! $link) {
            return null;
        }
        ['name' => $name, 'hint' => $hint] = ObsidianPersonNote::linkName($link);
        $candidates = Person::with(['facts' => fn ($query) => $query->whereIn('type', [FactType::GivenName, FactType::Surname])])->get()
            ->filter(fn (Person $p): bool => in_array($name, self::spellings($p), true));
        $primary = $candidates->filter(fn (Person $p): bool => $p->name === $name);
        $candidates = $primary->isNotEmpty() ? $primary : $candidates;
        if ($candidates->count() > 1 && preg_match('/\d{4}/', (string) $hint, $year)) {
            $candidates = $candidates->filter(fn (Person $p): bool => str_contains((string) $p->birth_date, $year[0])) ?: $candidates;
        }

        return $candidates->first()?->id;
    }

    /**
     * For when no stored spelling matches: the person whose name is spelled nearly like the link's ("Kleppel" for
     * Klüppel, at most two letters apart once umlauts are folded). Only with a year in the link that fits their birth
     * or death: a near name alone is too weak, so callers suggest this match but never tick it.
     */
    public static function similarPersonId(?string $link): ?int
    {
        if (! $link || ! preg_match('/\d{4}/', (string) ObsidianPersonNote::linkName($link)['hint'])) {
            return null;
        }
        $fold = fn (string $name): string => Str::lower(Str::ascii($name));
        $name = $fold(ObsidianPersonNote::linkName($link)['name']);

        return Person::with(['facts' => fn ($query) => $query->whereIn('type', [FactType::GivenName, FactType::Surname])])->get()
            ->filter(fn (Person $p): bool => self::fitsLink($p, $link))
            ->map(fn (Person $p): array => [$p->id, min(array_map(fn (string $s): int => levenshtein($name, $fold($s)), self::spellings($p)))])
            ->filter(fn (array $match): bool => $match[1] <= 2)
            ->sortBy(1)->first()[0] ?? null;
    }

    /** @return list<string> "Vornamen Nachname" for every stored spelling of either */
    private static function spellings(Person $person): array
    {
        $all = fn (string $column, FactType $type): array => $person->facts->where('type', $type)->pluck('value')
            ->push($person->{$column})->filter()->unique()->whenEmpty(fn ($names) => $names->push(''))->all();

        return collect($all('given_name', FactType::GivenName))->crossJoin($all('surname', FactType::Surname))
            ->map(fn (array $pair): string => trim(implode(' ', $pair)))->all();
    }

    /**
     * Whether the year in a link's brackets ("(1885)", "(um 1742)", "(† 1745)") is in the person's birth or death date.
     * Names repeat across generations, so a match by name alone is only good enough to suggest, not to tick.
     */
    public static function fitsLink(?Person $person, string $link): bool
    {
        if (! $person) {
            return false;
        }

        return ! preg_match('/\d{4}/', (string) ObsidianPersonNote::linkName($link)['hint'], $year)
            || str_contains("{$person->birth_date} {$person->death_date}", $year[0]);
    }

    /** "Nr. 496 ‹ Register ‹ Archiv", most specific first so it survives a narrow column; "neu: " when it will be created */
    public static function sourceLabel(array $source): string
    {
        $parentId = null;
        foreach ($source['path'] as $title) {
            $parentId = $parentId === false ? false : (Source::where('parent_id', $parentId)->where('title', $title)->value('id') ?? false);
        }

        return ($parentId === false ? 'neu: ' : '').implode(' ‹ ', array_reverse($source['path']));
    }

    /**
     * @param  array<string, mixed>  $note  parsed note (ObsidianPersonNote::parse)
     * @param  array<string, mixed>  $choices  form state: person_id ('new' or id), sex, father_id, mother_id, set_parents,
     *                                         replace_unsourced, facts[], families[{partner_id, facts[]}],
     *                                         children[{import, child_id, partner_id}], append_notes, notes_text;
     *                                         each fact row: import, type, value, date, place, status, note — rows are in
     *                                         the note's order (the form can't add, drop or reorder them)
     */
    public function apply(array $note, array $choices): Person
    {
        return DB::transaction(function () use ($note, $choices): Person {
            $person = $choices['person_id'] === 'new'
                ? Person::create(['sex' => $choices['sex'] ?? null])
                : Person::findOrFail($choices['person_id']);

            $parents = array_values(array_filter([$choices['father_id'] ?? null, $choices['mother_id'] ?? null]));
            $current = $person->parentFamily;
            $alreadyLinked = $current && array_diff($parents, [$current->partner1_id, $current->partner2_id]) === [];
            if (! empty($choices['set_parents']) && $parents && ! $alreadyLinked) {
                $person->update(['parent_family_id' => $this->family($choices['father_id'] ?: null, $choices['mother_id'] ?: null)->id]);
            }
            $this->keepParentEvidence($person, $note['parents'] ?? [], [$choices['father_id'] ?? null, $choices['mother_id'] ?? null]);

            $this->addFacts($person, $note['facts'], $choices['facts'] ?? [], (bool) ($choices['replace_unsourced'] ?? false));

            foreach (array_values($choices['families'] ?? []) as $i => $familyChoice) {
                $rows = array_filter($familyChoice['facts'] ?? [], fn (array $row): bool => ! empty($row['import']));
                if ($rows === []) {
                    continue;
                }
                $family = $this->family($person->id, $familyChoice['partner_id'] ?: null);
                $this->addFacts($family, $note['families'][$i]['facts'], $rows, (bool) ($choices['replace_unsourced'] ?? false));
            }

            foreach ($choices['children'] ?? [] as $row) {
                $child = ! empty($row['import']) && ! empty($row['child_id']) ? Person::find($row['child_id']) : null;
                // only children without parents: an existing link came from the child's own note and names both parents
                if ($child && ! $child->parent_family_id && ! $child->is($person)) {
                    $partner = $row['partner_id'] ?: null;
                    $family = $person->sex === 'f' ? $this->family($partner, $person->id) : $this->family($person->id, $partner);
                    $child->update(['parent_family_id' => $family->id]);
                }
            }

            if (! empty($choices['append_notes']) && filled($choices['notes_text'] ?? null)) {
                $person->update(['notes' => trim(($person->notes ? $person->notes."\n\n" : '').$choices['notes_text'])]);
            }

            return $person->fresh();
        });
    }

    /**
     * The note's evidence for each parent ("(✓ Belegt)"), kept at the link to the partner of the parent family who
     * is that parent — a family may have them in either order. A chosen parent who isn't in the family gets nothing.
     *
     * @param  list<array{link: string, status: ?string}>  $parents  as in the note, in the order of $parentIds
     * @param  array<int, mixed>  $parentIds  the people chosen for them
     */
    private function keepParentEvidence(Person $person, array $parents, array $parentIds): void
    {
        $family = Family::find($person->parent_family_id);
        foreach ($parentIds as $i => $parentId) {
            $status = $parents[$i]['status'] ?? null;
            if (! $family || ! $parentId || ! $status) {
                continue;
            }
            $column = match ((int) $parentId) {
                $family->partner1_id => 'parent1_status',
                $family->partner2_id => 'parent2_status',
                default => null,
            };
            if ($column) {
                $person->update([$column => $status]);
            }
        }
    }

    /** The family of these two partners in either order, created when there is none. */
    private function family(?int $a, ?int $b): Family
    {
        return Family::where(fn ($q) => $q->where('partner1_id', $a)->where('partner2_id', $b))
            ->orWhere(fn ($q) => $q->where('partner1_id', $b)->where('partner2_id', $a))
            ->first()
            ?? Family::create(['partner1_id' => $a, 'partner2_id' => $b]);
    }

    /**
     * @param  list<array<string, mixed>>  $parsed  rows as parsed, holding the sources
     * @param  array<array<string, mixed>>  $rows  the same rows as edited in the form, in the same order
     */
    private function addFacts(Person|Family $subject, array $parsed, array $rows, bool $replaceUnsourced): void
    {
        $rows = array_filter(array_values($rows), fn (array $row): bool => ! empty($row['import']) && filled($row['type']));
        if ($replaceUnsourced) {
            // e.g. values from the Kekulé list: unchecked, no source, no note, of a kind the note now documents
            $subject->facts()->whereIn('type', array_unique(array_column($rows, 'type')))
                ->where('status', FactStatus::Unchecked->value)->whereNull('note')->whereDoesntHave('sources')
                ->get()->each->delete();
        }

        foreach ($rows as $i => $row) {
            $attributes = [
                'type' => $row['type'],
                'value' => $row['value'] ?: null,
                'date' => $row['date'] ?: null,
                'place' => $row['place'] ?: null,
            ];
            // the same data point again (a second import, or the same value from another note): only add sources
            $fact = $subject->facts()->where($attributes)->first()
                ?? $subject->facts()->create($attributes + ['status' => $row['status'], 'note' => $row['note'] ?: null]);
            $sourceIds = array_map(fn (array $source): int => $this->source($source)->id, $parsed[$i]['sources'] ?? []);
            $fact->sources()->syncWithoutDetaching($sourceIds);
        }
    }

    /** Walks Archiv › Register › Eintrag, reusing what exists; the link and scan names go to the deepest level. */
    private function source(array $source): Source
    {
        $node = null;
        foreach ($source['path'] as $depth => $title) {
            $isLeaf = $depth === array_key_last($source['path']);
            $node = Source::firstOrCreate(
                ['parent_id' => $node?->id, 'title' => $title],
                $isLeaf ? [
                    'url' => $source['url'],
                    'description' => $source['files'] ? 'Scans im Obsidian-Vault: '.implode(', ', $source['files']) : null,
                ] : [],
            );
            if ($isLeaf && ! $node->url && $source['url']) {
                $node->update(['url' => $source['url']]);
            }
        }

        return $node;
    }
}
