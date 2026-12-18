<?php

namespace Tests\Feature;

use App\FactStatus;
use App\FactType;
use App\Filament\Resources\People\Pages\CreatePerson;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\Sources\Pages\EditSource;
use App\Filament\Resources\Sources\RelationManagers\FactsRelationManager;
use App\Models\Fact;
use App\Models\Family;
use App\Models\Person;
use App\Models\Source;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cached_columns_follow_the_primary_variant(): void
    {
        $person = Person::create();
        $person->addFacts([['type' => 'surname', 'value' => 'Visca']]);
        $variant = $person->facts()->create(['type' => FactType::Surname, 'value' => 'Viska', 'status' => FactStatus::Hint]);

        $this->assertSame('Visca', $person->fresh()->surname, 'a plain variant does not replace the primary value');

        $person->facts()->where('value', 'Visca')->update(['is_primary' => false]);
        $variant->update(['is_primary' => true]);
        $this->assertSame('Viska', $person->fresh()->surname);

        $variant->delete();
        $this->assertSame('Visca', $person->fresh()->surname, 'falls back to the remaining variant');

        $person->facts()->create(['type' => FactType::Birth, 'date' => '1858', 'place' => 'Brühl', 'status' => FactStatus::Disproven]);
        $person->facts()->create(['type' => FactType::Birth, 'date' => 'um 1859', 'place' => 'Köln']);
        $this->assertSame(['um 1859', 'Köln'], [$person->fresh()->birth_date, $person->fresh()->birth_place], 'a disproven event is not picked as fallback');
    }

    public function test_timeline_entries_are_listed_by_year_and_the_latest_is_cached(): void
    {
        $person = Person::create();
        $person->addFacts([
            ['type' => 'occupation', 'value' => 'Klempner', 'date' => '1890', 'place' => 'Köln-Ehrenfeld'],
            ['type' => 'occupation', 'value' => 'Büttner', 'date' => 'um 1885'],
        ]);
        $person->facts()->update(['is_primary' => false]);
        $person->syncFactColumns();

        $this->assertSame('Klempner', $person->fresh()->occupation);

        $data = $this->actingAs(User::factory()->create())->get(route('tree'))->viewData('data');
        $occupation = collect($data['people'][$person->id]['facts'])->firstWhere('type', 'occupation');
        $this->assertTrue($occupation['timeline']);
        $this->assertSame(['um 1885', '1890'], array_column($occupation['values'], 'date'));
    }

    public function test_person_is_created_with_facts_and_a_new_source_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create());
        $source = Source::factory()->create();
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreatePerson::class)
            ->fillForm([
                'sex' => 'm',
                'facts' => [
                    ['type' => 'given_name', 'value' => 'Heinrich', 'status' => 'unchecked', 'is_primary' => true, 'sources' => []],
                    ['type' => 'surname', 'value' => 'Viska', 'status' => 'proven', 'is_primary' => true, 'sources' => [$source->id]],
                    ['type' => 'surname', 'value' => 'Visca', 'status' => 'hint', 'is_primary' => false, 'sources' => []],
                    ['type' => 'birth', 'value' => '', 'date' => '13.01.1889', 'place' => 'Köln-Ehrenfeld', 'status' => 'proven', 'is_primary' => true, 'sources' => [$source->id]],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $person = Person::sole();
        $this->assertSame(['Heinrich', 'Viska', '13.01.1889'], [$person->given_name, $person->surname, $person->birth_date]);
        $this->assertCount(4, $person->facts);
        $this->assertSame(['surname', 'birth'], $source->facts()->get()->map(fn (Fact $fact) => $fact->type->value)->all());
        $this->assertSame(1889, $person->primaryFact(FactType::Birth)->sort_year);
    }

    public function test_one_source_backs_facts_of_several_people_and_shows_in_the_tree(): void
    {
        $source = Source::factory()->create(['title' => 'Kirchenbuch Köln 1884']);
        $facts = Fact::factory()->count(2)->create(['type' => FactType::Birth, 'value' => null, 'date' => '1884', 'place' => 'Köln']);
        $source->facts()->attach($facts);

        $data = $this->actingAs(User::factory()->create())->get(route('tree'))->assertOk()->viewData('data');

        foreach ($facts as $fact) {
            $birth = collect($data['people'][$fact->subject_id]['facts'])->firstWhere('type', 'birth');
            $this->assertSame([$source->id], $birth['values'][0]['sources']);
            $this->assertSame('Köln', $birth['values'][0]['place']);
        }
        $this->assertSame('Kirchenbuch Köln 1884', $data['sources'][$source->id]['title']);
    }

    public function test_a_page_cites_with_its_book_and_cannot_contain_its_own_book(): void
    {
        $book = Source::factory()->create(['title' => 'Adressbuch Köln 1890', 'url' => 'https://example.org/adressbuch-1890']);
        $page = Source::factory()->create(['title' => 'S. 412', 'parent_id' => $book->id, 'url' => null]);
        $scan = Source::factory()->create(['title' => 'S. 413', 'parent_id' => $book->id, 'url' => 'https://example.org/adressbuch-1890/413']);
        $fact = Fact::factory()->create(['type' => FactType::Occupation, 'value' => 'Klempner', 'date' => '1890']);
        $page->facts()->attach($fact);

        $this->assertSame('Adressbuch Köln 1890 › S. 412', $page->path);
        $this->assertEqualsCanonicalizing([$page->id, $scan->id], $book->descendantIds());

        $data = $this->actingAs(User::factory()->create())->get(route('tree'))->viewData('data');
        $this->assertSame('Adressbuch Köln 1890 › S. 412', $data['sources'][$page->id]['title']);
        $this->assertSame('https://example.org/adressbuch-1890', $data['sources'][$page->id]['url'], 'a page without a link opens its book');
        $this->assertSame('https://example.org/adressbuch-1890/413', $data['sources'][$scan->id]['url'], 'its own link wins');

        $book->delete();
        $this->assertNull($page->fresh()->parent_id, 'deleting a book keeps its pages and their citations');
        $this->assertSame([$fact->id], $page->facts()->pluck('facts.id')->all());
    }

    public function test_source_files_are_only_served_to_logged_in_users(): void
    {
        Storage::fake('local');
        $path = UploadedFile::fake()->create('urkunde.pdf', 10, 'application/pdf')->store('sources', 'local');
        $source = Source::factory()->create(['file_path' => $path, 'file_name' => 'urkunde.pdf']);

        $this->get(route('sources.file', $source))->assertRedirect();
        $this->actingAs(User::factory()->create())->get(route('sources.file', $source))
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $source->delete();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_attaching_a_data_point_finds_it_by_the_name_of_its_person_or_family(): void
    {
        $artur = Person::create();
        $artur->addFacts([['type' => 'given_name', 'value' => 'Artur'], ['type' => 'surname', 'value' => 'Visca'], ['type' => 'birth', 'date' => '1888']]);
        $erna = Person::create();
        $erna->addFacts([['type' => 'given_name', 'value' => 'Erna'], ['type' => 'surname', 'value' => 'Klein'], ['type' => 'birth', 'date' => '1888']]);
        $marriage = Family::create(['partner1_id' => $artur->id, 'partner2_id' => $erna->id])->facts()->create(['type' => FactType::Marriage, 'date' => '1912']);
        $arturBirth = $artur->facts()->where('type', 'birth')->sole();
        $artur->facts()->create(['type' => FactType::Surname, 'value' => 'Viska', 'is_primary' => false]); // as an address book spells him
        $source = Source::factory()->create();

        $this->actingAs(User::factory()->create());
        // what the search box of the attach dialog offers, as fact ids
        $search = fn (string $words): array => array_map(fn (array $option): int => (int) $option['value'], Livewire::test(FactsRelationManager::class, ['ownerRecord' => $source, 'pageClass' => EditSource::class])
            ->mountTableAction(AttachAction::class)
            ->instance()->callSchemaComponentMethod('mountedActionSchema0.recordId', 'getSearchResultsForJs', ['search' => $words]));

        $this->assertContains($arturBirth->id, $search('Visca 1888'), 'surname and date together');
        $this->assertNotContains($erna->facts()->where('type', 'birth')->sole()->id, $search('Visca 1888'));
        $this->assertSame([$marriage->id], $search('Klein 1912'), 'a family is found by a partner\'s name');
        $this->assertContains($arturBirth->id, $search('artur'), 'given names, any case');
        $this->assertContains($arturBirth->id, $search('Viska 1888'), 'a spelling variant of the name');
    }

    public function test_the_people_list_shows_how_well_birth_death_and_occupation_are_backed(): void
    {
        $person = Person::create();
        $person->facts()->create(['type' => FactType::Birth, 'date' => '1888', 'status' => FactStatus::Proven]);
        $person->facts()->create(['type' => FactType::Death, 'date' => 'um 1950', 'status' => FactStatus::Hint]);

        $this->actingAs(User::factory()->create());
        $table = Livewire::test(ListPeople::class)->assertCanSeeTableRecords([$person])->instance()->getTable();
        $status = function (string $name) use ($table, $person): array {
            $column = $table->getColumn($name)->record($person->fresh());

            return [$column->getIcon($column->getState()), $column->getTooltip()];
        };

        $this->assertSame([FactStatus::Proven->getIcon(), 'Belegt'], $status('birth_date'));
        $this->assertSame([FactStatus::Hint->getIcon(), 'Indiz'], $status('death_date'));
        $this->assertSame([null, null], $status('occupation'), 'no data point, no status');
    }

    public function test_the_evidence_for_each_parent_is_edited_next_to_the_parent_family(): void
    {
        $father = Person::create();
        $father->addFacts([['type' => 'given_name', 'value' => 'Peter'], ['type' => 'surname', 'value' => 'Beispiel']]);
        $family = Family::create(['partner1_id' => $father->id]);
        $child = Person::create(['parent_family_id' => $family->id]);

        $undoRepeaterFake = Repeater::fake();
        $this->actingAs(User::factory()->create());
        Livewire::test(EditPerson::class, ['record' => $child->id])
            ->assertSee('Beleg: Peter Beispiel')
            ->fillForm(['parent1_status' => 'proven', 'parent2_status' => 'hint'])
            ->call('save')->assertHasNoFormErrors();
        $undoRepeaterFake();

        $this->assertSame([FactStatus::Proven, FactStatus::Hint], [$child->fresh()->parent1_status, $child->fresh()->parent2_status]);
    }

    public function test_the_evidence_for_a_parent_goes_when_the_parent_or_the_family_changes(): void
    {
        $family = Family::create(['partner1_id' => Person::create()->id, 'partner2_id' => Person::create()->id]);
        $child = Person::create(['parent_family_id' => $family->id, 'parent1_status' => 'proven', 'parent2_status' => 'hint']);
        $sibling = Person::create(['parent_family_id' => $family->id, 'parent1_status' => 'proven', 'parent2_status' => 'hint']);

        $family->update(['partner2_id' => Person::create()->id]); // the mother was the wrong one
        $this->assertSame([FactStatus::Proven, null], [$child->fresh()->parent1_status, $child->fresh()->parent2_status]);
        $this->assertNull($sibling->fresh()->parent2_status);

        $child->update(['parent_family_id' => Family::create()->id]); // linked to another family
        $this->assertSame([null, null], [$child->fresh()->parent1_status, $child->fresh()->parent2_status]);

        $child->update(['parent_family_id' => $family->id, 'parent1_status' => 'hint']); // given along: kept
        $this->assertSame(FactStatus::Hint, $child->fresh()->parent1_status);
    }

    public function test_the_panel_saves_only_what_was_changed_there(): void
    {
        $person = Person::create();
        $person->addFacts([['type' => 'given_name', 'value' => 'Artur'], ['type' => 'birth', 'date' => '1888'], ['type' => 'occupation', 'value' => 'Klempner']]);
        [$given, $birth, $occupation] = $person->facts()->orderBy('id')->get()->all();
        $source = Source::factory()->create();
        $birth->sources()->attach($source);
        $row = fn (Fact $fact, array $changes = []): array => $changes + ['id' => $fact->id, 'type' => $fact->type->value, 'value' => $fact->value,
            'date' => $fact->date, 'place' => $fact->place, 'status' => $fact->status->value, 'note' => $fact->note, 'is_primary' => $fact->is_primary];

        // meanwhile, in the admin: a new data point, and the occupation corrected
        $elsewhere = $person->facts()->create(['type' => FactType::Residence, 'value' => 'Venloer Str. 12', 'status' => FactStatus::Proven]);
        $person->facts()->find($occupation->id)->update(['value' => 'Klempnermeister']);

        $this->putJson("/people/{$person->id}/facts", ['facts' => []])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->putJson("/people/{$person->id}/facts", [
            'facts' => [
                $row($given, ['value' => 'Arthur']),
                $row($birth, ['status' => 'proven', 'place' => 'Köln']),
                ['type' => 'religion', 'value' => 'katholisch', 'status' => 'hint', 'is_primary' => false],
                ['type' => 'nationality', 'value' => '', 'date' => '', 'place' => '', 'status' => 'unchecked'], // added and left empty
            ],
            'removed' => [],
        ])->assertOk()->assertJsonPath('given_name', 'Arthur')->assertJsonPath('birth_place', 'Köln');

        $person->refresh()->load('facts.sources');
        $this->assertEqualsCanonicalizing(['given_name', 'birth', 'occupation', 'residence', 'religion'], $person->facts->pluck('type.value')->all(), 'empty row dropped, nothing else lost');
        $this->assertSame('Klempnermeister', $person->occupation, 'a data point the panel did not touch keeps its newer value');
        $this->assertTrue($person->facts->contains($elsewhere), 'one added elsewhere survives');
        $this->assertSame([$source->id], $person->primaryFact(FactType::Birth)->sources->pluck('id')->all(), 'sources stay with an edited data point');

        $this->putJson("/people/{$person->id}/facts", ['facts' => [], 'removed' => [$occupation->id]])->assertOk();
        $this->assertNull($person->fresh()->occupation, 'removed in the panel: gone, cached columns follow');

        $stranger = Person::create();
        $stranger->addFacts([['type' => 'surname', 'value' => 'Fremd']]);
        $foreign = $stranger->facts()->sole();
        $this->putJson("/people/{$person->id}/facts", ['facts' => [$row($foreign)], 'removed' => []])->assertJsonValidationErrors('facts.0.id');
        $this->putJson("/people/{$person->id}/facts", ['facts' => [], 'removed' => [$foreign->id]])->assertJsonValidationErrors('removed.0');
        $this->putJson("/people/{$person->id}/facts", ['facts' => [['type' => 'marriage', 'date' => '1912', 'status' => 'proven']], 'removed' => []])
            ->assertJsonValidationErrors('facts.0.type');
        $this->assertSame('Fremd', $stranger->fresh()->surname, 'another person\'s data point is never touched');
    }

    public function test_the_panel_assigns_and_removes_sources_of_a_data_point(): void
    {
        $person = Person::create();
        $person->addFacts([['type' => 'birth', 'date' => '1888'], ['type' => 'death', 'date' => '1950']]);
        [$birth, $death] = $person->facts()->orderBy('id')->get()->all();
        [$church, $registry, $census] = Source::factory()->count(3)->create()->all();
        $birth->sources()->attach($church);
        $death->sources()->attach($registry);
        $row = fn (Fact $fact, array $changes): array => $changes + ['id' => $fact->id, 'type' => $fact->type->value, 'date' => $fact->date, 'status' => 'unchecked'];

        $this->actingAs(User::factory()->create());
        $this->putJson("/people/{$person->id}/facts", ['removed' => [], 'facts' => [
            $row($birth, ['sources' => [$registry->id, $census->id]]), // church taken off, two assigned
            ['type' => 'baptism', 'date' => '1888', 'status' => 'hint', 'sources' => [$church->id]],
        ]])->assertOk()->assertJsonPath('facts.0.values.0.sources', [$registry->id, $census->id]);

        $this->assertEqualsCanonicalizing([$registry->id, $census->id], $birth->sources()->pluck('sources.id')->all());
        $this->assertSame([$church->id], $person->facts()->where('type', 'baptism')->sole()->sources()->pluck('sources.id')->all());
        $this->assertSame([$registry->id], $death->sources()->pluck('sources.id')->all(), 'a data point sent without sources keeps them');

        $this->putJson("/people/{$person->id}/facts", ['removed' => [], 'facts' => [$row($birth, ['sources' => [999]])]])
            ->assertJsonValidationErrors('facts.0.sources.0');
    }

    public function test_the_panel_edits_the_data_points_of_a_marriage(): void
    {
        $family = Family::create(['partner1_id' => Person::create()->id, 'partner2_id' => Person::create()->id]);
        $family->addFacts([['type' => 'marriage', 'date' => '1912', 'place' => 'Köln']]);
        $marriage = $family->facts()->sole();
        $source = Source::factory()->create();
        $marriage->sources()->attach($source);
        $other = Family::create();
        $other->addFacts([['type' => 'divorce', 'date' => '1930']]);

        $this->putJson("/families/{$family->id}/facts", ['facts' => [], 'removed' => []])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->putJson("/families/{$family->id}/facts", ['removed' => [], 'facts' => [
            ['id' => $marriage->id, 'type' => 'marriage', 'date' => '12.05.1912', 'place' => 'Köln', 'status' => 'proven', 'is_primary' => true],
            ['type' => 'church_marriage', 'date' => '1912', 'place' => 'St. Ursula', 'status' => 'hint', 'sources' => [$source->id]],
        ]])->assertOk()
            ->assertJsonPath('date', '12.05.1912')
            ->assertJsonPath('p1', $family->partner1_id)
            ->assertJsonPath('facts.0.values.0.sources', [$source->id]);

        $family->refresh();
        $this->assertSame('12.05.1912', $family->marriage_date, 'the cached column follows');
        $this->assertSame([$source->id], $marriage->sources()->pluck('sources.id')->all(), 'a row sent without sources keeps them');
        $this->assertSame([$source->id], $family->facts()->where('type', 'church_marriage')->sole()->sources()->pluck('sources.id')->all());

        $this->putJson("/families/{$family->id}/facts", ['removed' => [], 'facts' => [['type' => 'birth', 'date' => '1888', 'status' => 'unchecked']]])
            ->assertJsonValidationErrors('facts.0.type');
        $this->putJson("/families/{$family->id}/facts", ['facts' => [], 'removed' => [$other->facts()->sole()->id]])
            ->assertJsonValidationErrors('removed.0');
        $this->assertSame(1, $other->facts()->count(), 'another family\'s data point is never touched');
    }

    public function test_the_panel_creates_a_source_on_its_own_or_below_another(): void
    {
        $book = Source::factory()->create(['title' => 'Taufbuch St. Marien']);

        $this->postJson('/sources', ['title' => 'S. 12'])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->postJson('/sources', ['title' => 'Standesamt Siegen'])->assertCreated()->assertJsonPath('title', 'Standesamt Siegen');
        $page = $this->postJson('/sources', ['title' => 'S. 12', 'parent_id' => $book->id])->assertCreated()
            ->assertJsonPath('title', 'Taufbuch St. Marien › S. 12')
            ->json();

        $this->assertSame($book->id, Source::find($page['id'])->parent_id);
        $this->postJson('/sources', ['title' => ''])->assertJsonValidationErrors('title');
        $this->postJson('/sources', ['title' => 'S. 13', 'parent_id' => 999])->assertJsonValidationErrors('parent_id');
    }
}
