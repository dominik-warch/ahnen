<?php

namespace Tests\Feature;

use App\FactStatus;
use App\FactType;
use App\Filament\Pages\ImportObsidianPerson;
use App\Models\Family;
use App\Models\Person;
use App\Models\Source;
use App\Models\User;
use App\ObsidianPersonImporter;
use App\ObsidianPersonNote;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class ObsidianPersonImportTest extends TestCase
{
    use RefreshDatabase;

    private const NOTE = <<<'MD'
    ---
    tags: [person]
    ---

    # Franz Beispiel (1858)

    **Kekulé:** Anna 16  
    **Kurz:** Klempner in Musterstadt.  
    **Eltern:** [[Peter Beispiel (um 1812)]] (✓ Belegt) ⚭ [[Vera Muster (um 1822)]] (~ Indiz)  
    **Partner:** [[Gerda Probe (1863)]]  
    **Kinder:** [[Klara Beispiel (1885)]], [[Otto Beispiel (1887)]]  

    ## Datenpunkte

    - [x] **Nachname** · Beispiel · 15.05.1884 · ✓ Belegt
        - Quelle: Landesarchiv › Heiratsregister 1884 › Nr. 496 · [Link](https://example.org/496) · [[scan 1.jpg]] · [[scan 2.jpg]]
    - [x] **Nachname** · Bayspiel · 1886 · Musterstadt · ✓ Belegt
        - Quelle: Adressbücher › Adressbuch 1886, S. 215 · [Link](https://example.org/1886)
    - [x] **Geburt** · 19.11.1858 · Dorf (heute Stadt) · ~ Indiz
        - Quelle: Landesarchiv › Heiratsregister 1884 › Nr. 496 · [Link](https://example.org/496)
        - Anmerkung: Jahr unsicher gelesen
    - [x] **Taufe** · Dorf · ? Ungeprüft
        - Quelle: Kirchenbuch Dorf
    - [ ] **Erwähnung / Sonstiges** · Geburtseintrag nicht eingesehen · zwischen 09.08.1891 und 08.08.1892 · Dorf · ~ Indiz
        - Quelle: Landesarchiv › Zivilstandsregister 1858

    ## Familie: ⚭ [[Gerda Probe (1863)]]

    - [x] **Heirat** · Nr. 496 · 15.05.1884 · Musterstadt · ✓ Belegt
        - Quelle: Landesarchiv › Heiratsregister 1884 › Nr. 496 · [Link](https://example.org/496)

    ## Offen

    - Sterbedatum suchen

    ## Referenzen
    - [[Personen]]
    MD;

    public function test_note_is_read_into_data_points_relations_and_sources(): void
    {
        $note = ObsidianPersonNote::parse(self::NOTE);

        $this->assertSame(['Franz Beispiel (1858)', 'Franz Beispiel', 16], [$note['title'], $note['name'], $note['kekule']]);
        $this->assertSame([['link' => 'Peter Beispiel (um 1812)', 'status' => 'proven'], ['link' => 'Vera Muster (um 1822)', 'status' => 'hint']], $note['parents']);
        $this->assertSame(['Gerda Probe (1863)'], $note['partners']);
        $this->assertSame(['Klara Beispiel (1885)', 'Otto Beispiel (1887)'], $note['children']);
        $this->assertSame(['Sterbedatum suchen'], $note['open']);

        [$surname, $variant, $birth, $baptism, $mention] = $note['facts'];
        $this->assertSame(['surname', 'Beispiel', '15.05.1884', null, 'proven'], [$surname['type'], $surname['value'], $surname['date'], $surname['place'], $surname['status']]);
        $this->assertSame(['Bayspiel', '1886', 'Musterstadt'], [$variant['value'], $variant['date'], $variant['place']]);
        $this->assertSame([null, '19.11.1858', 'Dorf (heute Stadt)', 'hint', 'Jahr unsicher gelesen'], [$birth['value'], $birth['date'], $birth['place'], $birth['status'], $birth['note']]);
        $this->assertSame([null, null, 'Dorf'], [$baptism['value'], $baptism['date'], $baptism['place']], 'a lone field of an event is its place');
        $this->assertSame(['zwischen 09.08.1891 und 08.08.1892', false], [$mention['date'], $mention['checked']]);
        $this->assertSame([
            'path' => ['Landesarchiv', 'Heiratsregister 1884', 'Nr. 496'],
            'url' => 'https://example.org/496',
            'files' => ['scan 1.jpg', 'scan 2.jpg'],
        ], $surname['sources'][0]);

        $this->assertSame('Gerda Probe (1863)', $note['families'][0]['partner']);
        $this->assertSame(['marriage', 'Nr. 496'], [$note['families'][0]['facts'][0]['type'], $note['families'][0]['facts'][0]['value']]);
    }

    public function test_the_admin_page_proposes_the_note_and_imports_on_confirm(): void
    {
        $this->actingAs(User::factory()->create());
        $wife = Person::create();
        $wife->addFacts([['type' => 'given_name', 'value' => 'Gerda'], ['type' => 'surname', 'value' => 'Probe']]);
        $klara = Person::create();
        $klara->addFacts([['type' => 'given_name', 'value' => 'Klara'], ['type' => 'surname', 'value' => 'Beispiel'], ['type' => 'birth', 'date' => '03.02.1885']]);

        $undoRepeaterFake = Repeater::fake();
        $page = Livewire::test(ImportObsidianPerson::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', self::NOTE)])
            ->assertFormSet([
                'person_id' => 'new', 'sex' => 'm', 'families.0.partner_id' => $wife->id,
                // the only partner is the other parent; Otto is not in the database yet
                'children.0.child_id' => $klara->id, 'children.0.partner_id' => $wife->id, 'children.0.import' => true,
                'children.1.child_id' => null, 'children.1.import' => false,
            ]);
        $this->assertSame(2, Person::count(), 'reading the note saves nothing');

        $page->call('import')->assertHasNoFormErrors()->assertRedirect();
        $undoRepeaterFake();

        $franz = Person::where('surname', 'Beispiel')->whereKeyNot($klara->id)->sole();
        $this->assertSame(['m', '19.11.1858'], [$franz->sex, $franz->birth_date]);
        $this->assertSame(4, $franz->facts()->count(), 'the unticked mention is left out');
        $this->assertSame('15.05.1884', Family::where('partner2_id', $wife->id)->sole()->marriage_date);
        $this->assertSame([$franz->id, $wife->id], [$klara->fresh()->parentFamily->partner1_id, $klara->fresh()->parentFamily->partner2_id]);
    }

    public function test_with_two_partners_no_child_is_linked_until_the_other_parent_is_chosen(): void
    {
        $this->actingAs(User::factory()->create());
        $klara = Person::create();
        $klara->addFacts([['type' => 'given_name', 'value' => 'Klara'], ['type' => 'surname', 'value' => 'Beispiel']]);
        $note = str_replace('**Partner:** [[Gerda Probe (1863)]]', '**Partner:** [[Gerda Probe (1863)]], [[Hilde Zweit (1870)]]', self::NOTE);

        $undoRepeaterFake = Repeater::fake();
        Livewire::test(ImportObsidianPerson::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', $note)])
            ->assertFormSet(['children.0.child_id' => $klara->id, 'children.0.partner_id' => null, 'children.0.import' => false]);
        $undoRepeaterFake();
    }

    public function test_children_are_linked_to_the_family_with_the_chosen_partner_unless_they_have_parents(): void
    {
        $franz = Person::create(['sex' => 'm']);
        $wife = Person::create(['sex' => 'f']);
        $orphan = Person::create();
        $elsewhere = Family::create(['partner1_id' => Person::create()->id]);
        $known = Person::create(['parent_family_id' => $elsewhere->id]);

        (new ObsidianPersonImporter)->apply(['facts' => [], 'families' => []], [
            'person_id' => $franz->id,
            'children' => [
                ['import' => true, 'child_id' => $orphan->id, 'partner_id' => $wife->id],
                ['import' => true, 'child_id' => $known->id, 'partner_id' => $wife->id],
            ],
        ]);

        $family = $orphan->fresh()->parentFamily;
        $this->assertSame([$franz->id, $wife->id], [$family->partner1_id, $family->partner2_id]);
        $this->assertSame($elsewhere->id, $known->fresh()->parent_family_id, 'a child with parents keeps them');
    }

    public function test_ticked_data_points_are_imported_with_shared_sources_and_family_links(): void
    {
        $franz = Person::create(['sex' => 'm']);
        $franz->addFacts([
            ['type' => 'given_name', 'value' => 'Franz'],
            ['type' => 'surname', 'value' => 'Beispiel'],
            ['type' => 'birth', 'date' => '1858', 'place' => 'Dorf'], // from the Kekulé list: unchecked, no source
        ]);
        $father = Person::create();
        $father->addFacts([['type' => 'given_name', 'value' => 'Peter'], ['type' => 'surname', 'value' => 'Beispiel']]);
        $wife = Person::create();
        $wife->addFacts([['type' => 'given_name', 'value' => 'Gerda'], ['type' => 'surname', 'value' => 'Probe']]);

        $note = ObsidianPersonNote::parse(self::NOTE);
        $this->assertSame($franz->id, ObsidianPersonImporter::suggestPersonId($note['title']));
        $this->assertSame($wife->id, ObsidianPersonImporter::suggestPersonId($note['families'][0]['partner']));
        $this->assertNull(ObsidianPersonImporter::suggestPersonId('Vera Muster (um 1822)'));

        $choices = [
            'person_id' => $franz->id,
            'father_id' => $father->id,
            'mother_id' => null,
            'set_parents' => true,
            'replace_unsourced' => true,
            'facts' => array_map(fn (array $row): array => $row + ['import' => $row['checked']], $note['facts']),
            'families' => [['partner_id' => $wife->id, 'facts' => [$note['families'][0]['facts'][0] + ['import' => true]]]],
            'append_notes' => true,
            'notes_text' => 'Obsidian: [[Franz Beispiel (1858)]]',
        ];
        (new ObsidianPersonImporter)->apply($note, $choices);

        $franz->refresh()->load('facts.sources');
        $this->assertSame($father->id, $franz->parentFamily->partner1_id);
        $this->assertSame(['19.11.1858', 'Dorf (heute Stadt)'], [$franz->birth_date, $franz->birth_place], 'the unsourced Kekulé birth was replaced');
        $this->assertCount(2, $franz->facts->where('type', FactType::Surname));
        $this->assertCount(0, $franz->facts->where('type', FactType::Mention), 'unticked rows stay out');
        $this->assertSame(FactStatus::Hint, $franz->primaryFact(FactType::Birth)->status);
        $this->assertStringContainsString('[[Franz Beispiel (1858)]]', $franz->notes);

        $page = Source::where('title', 'Nr. 496')->sole();
        $this->assertSame('Landesarchiv › Heiratsregister 1884 › Nr. 496', $page->path);
        $this->assertSame(['https://example.org/496', 'Scans im Obsidian-Vault: scan 1.jpg, scan 2.jpg'], [$page->url, $page->description]);
        $this->assertSame(1, Source::where('title', 'Landesarchiv')->count(), 'shared levels are created once');
        $this->assertSame(3, $page->facts()->count(), 'surname, birth and marriage cite the same entry');

        $family = Family::where('partner1_id', $franz->id)->where('partner2_id', $wife->id)->sole();
        $this->assertSame('15.05.1884', $family->marriage_date);
        $this->assertSame('Nr. 496 ‹ Heiratsregister 1884 ‹ Landesarchiv', ObsidianPersonImporter::sourceLabel($note['facts'][0]['sources'][0]));
        $this->assertSame('neu: Zivilstandsregister 1858 ‹ Landesarchiv', ObsidianPersonImporter::sourceLabel($note['facts'][4]['sources'][0]));

        $parentFamily = $franz->parent_family_id;
        $factsBefore = $franz->facts()->count();
        (new ObsidianPersonImporter)->apply($note, ['append_notes' => false] + $choices);
        $this->assertSame($factsBefore, $franz->facts()->count(), 'importing the same note again adds nothing twice');
        $this->assertSame(6, Source::count(), 'sources of unticked rows are not created');
        $this->assertSame($parentFamily, $franz->fresh()->parent_family_id, 'an existing parent family with the chosen parents stays');
        $this->assertSame(2, Family::count(), 'no half family for a parent that was not matched');
    }

    public function test_a_half_matched_parent_pair_keeps_the_existing_parent_family(): void
    {
        $father = Person::create();
        $mother = Person::create();
        $family = Family::create(['partner1_id' => $father->id, 'partner2_id' => $mother->id]);
        $child = Person::create(['parent_family_id' => $family->id]);

        (new ObsidianPersonImporter)->apply(['facts' => [], 'families' => []], [
            'person_id' => $child->id, 'father_id' => $father->id, 'mother_id' => null, 'set_parents' => true,
        ]);

        $this->assertSame($family->id, $child->fresh()->parent_family_id);
        $this->assertSame(1, Family::count());
    }

    public function test_a_namesake_from_another_year_is_suggested_but_not_ticked(): void
    {
        $this->actingAs(User::factory()->create());
        $aunt = Person::create();
        $aunt->addFacts([['type' => 'given_name', 'value' => 'Klara'], ['type' => 'surname', 'value' => 'Beispiel'], ['type' => 'birth', 'date' => '1850']]);
        Person::create()->addFacts([['type' => 'given_name', 'value' => 'Gerda'], ['type' => 'surname', 'value' => 'Probe']]);

        $undoRepeaterFake = Repeater::fake();
        Livewire::test(ImportObsidianPerson::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', self::NOTE)])
            ->assertFormSet(['children.0.child_id' => $aunt->id, 'children.0.import' => false]);
        $undoRepeaterFake();
    }

    public function test_parents_are_only_ticked_when_both_names_and_years_fit(): void
    {
        $this->actingAs(User::factory()->create());
        $person = fn (string $given, string $surname, string $born): Person => tap(Person::create())->addFacts([
            ['type' => 'given_name', 'value' => $given], ['type' => 'surname', 'value' => $surname], ['type' => 'birth', 'date' => $born],
        ]);
        $grandfather = $person('Peter', 'Beispiel', '1780'); // the note's father is Peter Beispiel (um 1812)
        $mother = $person('Vera', 'Muster', '1822');
        $file = fn (): UploadedFile => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', self::NOTE);

        Livewire::test(ImportObsidianPerson::class)->fillForm(['file' => $file()])
            ->assertFormSet(['father_id' => $grandfather->id, 'mother_id' => $mother->id, 'set_parents' => false]);

        $grandfather->facts()->where('type', 'birth')->sole()->update(['date' => 'um 1812']); // via the model: keeps birth_date in step
        Livewire::test(ImportObsidianPerson::class)->fillForm(['file' => $file()])
            ->assertFormSet(['set_parents' => true]);
    }

    public function test_people_are_also_found_by_a_stored_spelling_of_their_name(): void
    {
        $heinrich = Person::create();
        $heinrich->addFacts([['type' => 'given_name', 'value' => 'Heinrich'], ['type' => 'surname', 'value' => 'Klüppel']]);
        $heinrich->facts()->create(['type' => FactType::Surname, 'value' => 'Klaeppel', 'is_primary' => false]);
        $heinrich->facts()->create(['type' => FactType::GivenName, 'value' => 'Henricus', 'is_primary' => false]);

        $this->assertSame($heinrich->id, ObsidianPersonImporter::suggestPersonId('Heinrich Klaeppel (um 1797)'));
        $this->assertSame($heinrich->id, ObsidianPersonImporter::suggestPersonId('Henricus Klaeppel (um 1797)'), 'variants of both names');
        $this->assertNull(ObsidianPersonImporter::suggestPersonId('Heinrich Kleppel (um 1797)'), 'no guessing beyond what is stored');

        $other = Person::create();
        $other->addFacts([['type' => 'given_name', 'value' => 'Heinrich'], ['type' => 'surname', 'value' => 'Klaeppel']]);
        $this->assertSame($other->id, ObsidianPersonImporter::suggestPersonId('Heinrich Klaeppel'), 'a primary name beats a variant');
    }

    public function test_someone_elses_name_variant_does_not_hide_the_person_with_that_primary_name(): void
    {
        $francesco = Person::create();
        $francesco->addFacts([['type' => 'given_name', 'value' => 'Francesco'], ['type' => 'surname', 'value' => 'Visca']]);
        $franz = Person::create();
        $franz->addFacts([['type' => 'given_name', 'value' => 'Franz'], ['type' => 'surname', 'value' => 'Visca'], ['type' => 'birth', 'date' => '1858']]);
        $franz->facts()->create(['type' => FactType::GivenName, 'value' => 'Francesco', 'is_primary' => false]);

        // 1748 is a marriage year: it fits nobody's birth, which must not leave nobody
        $this->assertSame($francesco->id, ObsidianPersonImporter::suggestPersonId('Francesco Visca (⚭ 1748)'));
    }

    public function test_the_evidence_of_each_parent_is_kept_with_the_link_and_shown_in_the_tree(): void
    {
        $father = Person::create();
        $mother = Person::create();
        $family = Family::create(['partner1_id' => $mother->id, 'partner2_id' => $father->id]); // entered the other way round
        $franz = Person::create(['parent_family_id' => $family->id]);
        $note = ObsidianPersonNote::parse(self::NOTE); // Peter (✓ Belegt) ⚭ Vera (~ Indiz)

        (new ObsidianPersonImporter)->apply($note, ['person_id' => $franz->id, 'father_id' => $father->id, 'mother_id' => $mother->id, 'set_parents' => false]);

        $franz->refresh();
        $this->assertSame([FactStatus::Hint, FactStatus::Proven], [$franz->parent1_status, $franz->parent2_status], 'each status at its parent');

        $tree = $this->actingAs(User::factory()->create())->get(route('tree'))->viewData('data');
        $this->assertSame(FactStatus::Hint, $tree['people'][$franz->id]['parent1_status']);
    }

    public function test_no_evidence_is_kept_for_a_parent_who_was_not_linked(): void
    {
        $father = Person::create();
        $stranger = Person::create();
        $franz = Person::create();

        (new ObsidianPersonImporter)->apply(ObsidianPersonNote::parse(self::NOTE), [
            'person_id' => $franz->id, 'father_id' => $father->id, 'mother_id' => $stranger->id, 'set_parents' => false,
        ]);

        $this->assertSame([null, null], [$franz->fresh()->parent1_status, $franz->fresh()->parent2_status]);
    }

    public function test_a_similar_spelling_is_found_only_when_the_year_fits(): void
    {
        $heinrich = Person::create();
        $heinrich->addFacts([['type' => 'given_name', 'value' => 'Heinrich'], ['type' => 'surname', 'value' => 'Klüppel'], ['type' => 'birth', 'date' => '03.04.1797']]);

        $this->assertSame($heinrich->id, ObsidianPersonImporter::similarPersonId('Heinrich Kleppel (um 1797)'));
        $this->assertNull(ObsidianPersonImporter::similarPersonId('Heinrich Kleppel'), 'a near name alone is too weak');
        $this->assertNull(ObsidianPersonImporter::similarPersonId('Heinrich Kleppel (1850)'), 'another generation');
        $this->assertNull(ObsidianPersonImporter::similarPersonId('Heinrich Müller (1797)'), 'not near enough');
    }

    public function test_a_person_found_by_a_similar_spelling_is_suggested_marked_and_never_ticked(): void
    {
        $this->actingAs(User::factory()->create());
        $person = fn (string $given, string $surname, string $born): Person => tap(Person::create())->addFacts([
            ['type' => 'given_name', 'value' => $given], ['type' => 'surname', 'value' => $surname], ['type' => 'birth', 'date' => $born],
        ]);
        $father = $person('Peter', 'Beispil', 'um 1812'); // the note: Peter Beispiel (um 1812)
        $mother = $person('Vera', 'Muster', 'um 1822');
        $daughter = $person('Klara', 'Beispeil', '1885'); // the note: Klara Beispiel (1885)
        $person('Gerda', 'Probe', '1863');

        $undoRepeaterFake = Repeater::fake();
        Livewire::test(ImportObsidianPerson::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', self::NOTE)])
            ->assertFormSet([
                'father_id' => $father->id, 'mother_id' => $mother->id, 'set_parents' => false,
                'children.0.child_id' => $daughter->id, 'children.0.import' => false,
            ])
            ->assertSee('Nur ähnlich geschrieben');
        $undoRepeaterFake();
    }

    public function test_a_child_is_not_ticked_when_the_other_parent_was_found_only_by_a_similar_spelling(): void
    {
        $this->actingAs(User::factory()->create());
        $person = fn (string $given, string $surname, string $born): Person => tap(Person::create())->addFacts([
            ['type' => 'given_name', 'value' => $given], ['type' => 'surname', 'value' => $surname], ['type' => 'birth', 'date' => $born],
        ]);
        $daughter = $person('Klara', 'Beispiel', '1885');
        $wife = $person('Gerda', 'Prohbe', '1863'); // the note: Gerda Probe (1863)

        $undoRepeaterFake = Repeater::fake();
        Livewire::test(ImportObsidianPerson::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', self::NOTE)])
            ->assertFormSet(['children.0.child_id' => $daughter->id, 'children.0.partner_id' => $wife->id, 'children.0.import' => false]);
        $undoRepeaterFake();
    }

    public function test_a_similar_person_or_partner_is_only_named_because_choosing_them_already_imports(): void
    {
        $this->actingAs(User::factory()->create());
        $person = fn (string $given, string $surname, string $born): Person => tap(Person::create())->addFacts([
            ['type' => 'given_name', 'value' => $given], ['type' => 'surname', 'value' => $surname], ['type' => 'birth', 'date' => $born],
        ]);
        $person('Franz', 'Beispil', '1858'); // the note: Franz Beispiel (1858), e.g. a cousin of the same year
        $person('Gerda', 'Prohbe', '1863'); // the note's partner: Gerda Probe (1863)

        $undoRepeaterFake = Repeater::fake();
        Livewire::test(ImportObsidianPerson::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', self::NOTE)])
            ->assertFormSet(['person_id' => 'new', 'families.0.partner_id' => null])
            ->assertSee('Ähnlich geschrieben in der Datenbank: Franz Beispil (* 1858)')
            ->assertSee('Ähnlich geschrieben in der Datenbank: Gerda Prohbe (* 1863)');
        $undoRepeaterFake();
    }

    public function test_the_similar_name_hint_goes_once_another_person_is_chosen(): void
    {
        $this->actingAs(User::factory()->create());
        tap(Person::create())->addFacts([['type' => 'given_name', 'value' => 'Peter'], ['type' => 'surname', 'value' => 'Beispil'], ['type' => 'birth', 'date' => 'um 1812']]);
        $other = Person::create();

        Livewire::test(ImportObsidianPerson::class)
            ->fillForm(['file' => UploadedFile::fake()->createWithContent('Franz Beispiel (1858).md', self::NOTE)])
            ->assertSee('Nur ähnlich geschrieben')
            ->fillForm(['father_id' => $other->id])
            ->assertDontSee('Nur ähnlich geschrieben');
    }
}
