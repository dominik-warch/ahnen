<?php

namespace App\Http\Controllers;

use App\FactStatus;
use App\FactType;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\Sources\SourceResource;
use App\Models\Fact;
use App\Models\Family;
use App\Models\Person;
use App\Models\Source;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TreeController extends Controller
{
    public function show(): View
    {
        // Whole tree goes inline into the page: a few hundred people is tiny, and navigation then needs no requests.
        $people = Person::with('facts.sources:id')->get()->mapWithKeys(fn (Person $p) => [$p->id => $this->personJson($p)]);
        $families = Family::with('children:id,parent_family_id', 'facts.sources:id')->get()->mapWithKeys(fn (Family $f) => [$f->id => $this->familyJson($f)]);
        $sources = Source::all();
        $sources->each(fn (Source $s) => $s->setRelation('parent', $sources->find($s->parent_id))); // paths without a query per level
        $sources = $sources->mapWithKeys(fn (Source $s) => [$s->id => $this->sourceJson($s)]);

        return view('tree', ['data' => ['people' => $people, 'families' => $families, 'sources' => $sources,
            'factTypes' => FactType::options(false), 'familyFactTypes' => FactType::options(true)]]);
    }

    /** @return array<string, mixed> */
    public function updateNotes(Request $request, Person $person): array
    {
        $person->update($request->validate(['notes' => ['nullable', 'string', 'max:65000']]));

        return $this->personJson($person);
    }

    /**
     * A source made from the panel's source field: just a title, optionally below an existing source (a page in a
     * book). Link, description and file are added in the admin.
     */
    public function storeSource(Request $request): JsonResponse
    {
        $source = Source::create($request->validate([
            'title' => ['required', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:sources,id'],
        ]));

        return response()->json($this->sourceJson($source), 201);
    }

    /** @return array<string, mixed> */
    public function updateFacts(Request $request, Person $person): array
    {
        $this->writeFacts($request, $person);

        return $this->personJson($person->fresh()->load('facts.sources:id'));
    }

    /** @return array<string, mixed> */
    public function updateFamilyFacts(Request $request, Family $family): array
    {
        $this->writeFacts($request, $family);

        return $this->familyJson($family->fresh()->load('children:id,parent_family_id', 'facts.sources:id'));
    }

    /**
     * What the panel's editor changed: rows with an id are updated, rows without one are created, ids in "removed"
     * are deleted. A row's sources are set only when it brings them; otherwise they stay. Nothing else is written,
     * so data points added or corrected elsewhere since the page loaded stay. A row with nothing in it is dropped
     * (an existing one: deleted).
     */
    private function writeFacts(Request $request, Person|Family $subject): void
    {
        $own = $subject->facts()->pluck('id');
        $data = $request->validate([
            'facts' => ['present', 'array'],
            'removed' => ['present', 'array'],
            'removed.*' => ['integer', Rule::in($own)],
            'facts.*.id' => ['nullable', 'integer', Rule::in($own)],
            'facts.*.type' => ['required', Rule::in(array_keys(FactType::options($subject instanceof Family)))],
            'facts.*.value' => ['nullable', 'string', 'max:255'],
            'facts.*.date' => ['nullable', 'string', 'max:255'],
            'facts.*.place' => ['nullable', 'string', 'max:255'],
            'facts.*.status' => ['required', Rule::enum(FactStatus::class)],
            'facts.*.note' => ['nullable', 'string', 'max:255'],
            'facts.*.is_primary' => ['nullable', 'boolean'],
            'facts.*.sources' => ['sometimes', 'array'],
            'facts.*.sources.*' => ['integer', 'exists:sources,id'],
        ]);
        [$rows, $emptied] = collect($data['facts'])->partition(fn (array $row): bool => filled($row['value'] ?? null) || filled($row['date'] ?? null) || filled($row['place'] ?? null));
        $removed = collect($data['removed'])->merge($emptied->pluck('id')->filter());

        DB::transaction(function () use ($subject, $rows, $removed): void {
            $subject->facts()->whereIn('id', $removed)->get()->each->delete(); // one by one: keeps the cached columns in step
            foreach ($rows as $row) {
                $attributes = [
                    'type' => $row['type'],
                    'value' => $row['value'] ?? null ?: null,
                    'date' => $row['date'] ?? null ?: null,
                    'place' => $row['place'] ?? null ?: null,
                    'status' => $row['status'],
                    'note' => $row['note'] ?? null ?: null,
                    'is_primary' => (bool) ($row['is_primary'] ?? false),
                ];
                $fact = filled($row['id'] ?? null) ? tap($subject->facts()->findOrFail($row['id']))->update($attributes) : $subject->facts()->create($attributes);
                if (array_key_exists('sources', $row)) {
                    $fact->sources()->sync($row['sources']);
                }
            }
        });
    }

    /**
     * Data points per type in display order. Timeline kinds (occupation, residence …) list their entries by date;
     * otherwise the primary entry comes first and the rest are variants.
     *
     * @return list<array{type: string, label: string, timeline: bool, values: list<array{id: int, is_primary: bool, value: ?string, date: ?string, place: ?string, status: string, note: ?string, sources: list<int>}>}>
     */
    private function factsJson(Person|Family $subject): array
    {
        return collect(FactType::cases())
            ->map(function (FactType $type) use ($subject): ?array {
                $facts = $subject->facts->where('type', $type);
                if ($facts->isEmpty()) {
                    return null;
                }
                $primary = $subject->primaryFact($type);
                $ordered = $type->isTimeline()
                    ? $facts->sortBy(fn (Fact $fact): array => [$fact->sort_year ?? PHP_INT_MAX, $fact->id])
                    : $facts->sortBy(fn (Fact $fact): array => [$fact->is($primary) ? 0 : 1, $fact->id]);

                return [
                    'type' => $type->value,
                    'label' => $type->getLabel(),
                    'timeline' => $type->isTimeline(),
                    'values' => $ordered->values()->map(fn (Fact $fact): array => [
                        'id' => $fact->id,
                        'is_primary' => $fact->is_primary,
                        'value' => $fact->value,
                        'date' => $fact->date,
                        'place' => $fact->place,
                        'status' => $fact->status->value,
                        'note' => $fact->note,
                        'sources' => $fact->sources->pluck('id')->all(),
                    ])->all(),
                ];
            })
            ->filter()->values()->all();
    }

    /** @return array<string, mixed> */
    private function sourceJson(Source $s): array
    {
        return [
            'id' => $s->id,
            'title' => $s->path,
            'description' => $s->description,
            'url' => $s->web_url,
            'file_url' => $s->file_path ? route('sources.file', $s) : null,
            'edit_url' => SourceResource::getUrl('edit', ['record' => $s]),
        ];
    }

    /** @return array<string, mixed> */
    private function familyJson(Family $f): array
    {
        return [
            'id' => $f->id,
            'p1' => $f->partner1_id,
            'p2' => $f->partner2_id,
            'date' => $f->marriage_date,
            'place' => $f->marriage_place,
            'children' => $f->children->pluck('id'),
            'facts' => $this->factsJson($f),
        ];
    }

    /** @return array<string, mixed> */
    private function personJson(Person $p): array
    {
        return $p->only('id', 'given_name', 'surname', 'sex', 'birth_date', 'birth_place', 'death_date',
            'death_place', 'occupation', 'notes', 'parent_family_id', 'parent1_status', 'parent2_status') + [
                'notes_html' => $p->notes_html,
                'facts' => $this->factsJson($p),
                'edit_url' => PersonResource::getUrl('edit', ['record' => $p]),
            ];
    }
}
