<?php

namespace App\Http\Controllers;

use App\Filament\Resources\People\PersonResource;
use App\Models\Family;
use App\Models\Person;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TreeController extends Controller
{
    public function show(): View
    {
        // Whole tree goes inline into the page: a few hundred people is tiny, and navigation then needs no requests.
        $people = Person::all()->mapWithKeys(fn (Person $p) => [$p->id => $this->personJson($p)]);
        $families = Family::with('children:id,parent_family_id')->get()->mapWithKeys(fn (Family $f) => [$f->id => [
            'id' => $f->id,
            'p1' => $f->partner1_id,
            'p2' => $f->partner2_id,
            'date' => $f->marriage_date,
            'place' => $f->marriage_place,
            'children' => $f->children->pluck('id'),
        ]]);

        return view('tree', ['data' => ['people' => $people, 'families' => $families]]);
    }

    /** @return array<string, mixed> */
    public function updateNotes(Request $request, Person $person): array
    {
        $person->update($request->validate(['notes' => ['nullable', 'string', 'max:65000']]));

        return $this->personJson($person);
    }

    /** @return array<string, mixed> */
    private function personJson(Person $p): array
    {
        return $p->only('id', 'given_name', 'surname', 'sex', 'birth_date', 'birth_place', 'death_date',
            'death_place', 'occupation', 'notes', 'parent_family_id') + [
                'notes_html' => $p->notes_html,
                'edit_url' => PersonResource::getUrl('edit', ['record' => $p]),
            ];
    }
}
