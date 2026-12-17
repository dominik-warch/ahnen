<?php

namespace App\Http\Controllers;

use App\FactType;
use App\Filament\Resources\People\PersonResource;
use App\Filament\Resources\Sources\SourceResource;
use App\Models\Fact;
use App\Models\Family;
use App\Models\Person;
use App\Models\Source;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TreeController extends Controller
{
    public function show(): View
    {
        // Whole tree goes inline into the page: a few hundred people is tiny, and navigation then needs no requests.
        $people = Person::with('facts.sources:id')->get()->mapWithKeys(fn (Person $p) => [$p->id => $this->personJson($p)]);
        $families = Family::with('children:id,parent_family_id', 'facts.sources:id')->get()->mapWithKeys(fn (Family $f) => [$f->id => [
            'id' => $f->id,
            'p1' => $f->partner1_id,
            'p2' => $f->partner2_id,
            'date' => $f->marriage_date,
            'place' => $f->marriage_place,
            'children' => $f->children->pluck('id'),
            'facts' => $this->factsJson($f),
        ]]);
        $sources = Source::all();
        $sources->each(fn (Source $s) => $s->setRelation('parent', $sources->find($s->parent_id))); // paths without a query per level
        $sources = $sources->mapWithKeys(fn (Source $s) => [$s->id => [
            'id' => $s->id,
            'title' => $s->path,
            'description' => $s->description,
            'url' => $s->web_url,
            'file_url' => $s->file_path ? route('sources.file', $s) : null,
            'edit_url' => SourceResource::getUrl('edit', ['record' => $s]),
        ]]);

        return view('tree', ['data' => ['people' => $people, 'families' => $families, 'sources' => $sources]]);
    }

    /** @return array<string, mixed> */
    public function updateNotes(Request $request, Person $person): array
    {
        $person->update($request->validate(['notes' => ['nullable', 'string', 'max:65000']]));

        return $this->personJson($person);
    }

    /**
     * Data points per type in display order. Timeline kinds (occupation, residence …) list their entries by date;
     * otherwise the primary entry comes first and the rest are variants.
     *
     * @return list<array{type: string, label: string, timeline: bool, values: list<array{value: ?string, date: ?string, place: ?string, status: string, note: ?string, sources: list<int>}>}>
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
