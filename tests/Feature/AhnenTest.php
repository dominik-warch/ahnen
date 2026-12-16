<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AhnenTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_builds_kekule_families(): void
    {
        $md = <<<'MD'
        ## Ahnenlisten
        ### Linie Test (Kekulé)
        | Nr. | Name | * Geburt | † Tod | ⚭ Heirat | Links |
        |---|---|---|---|---|---|
        | 1 | Anna Muster | 01.02.1990 Musterstadt |  |  |  |
        | 2 | Franz Joseph Beispiel (auch Bayspiel) | 03.04.1858 (?) Dorf (Stadt) | nach 09/1916 (?), vor 1920; unklar | 06.07.1884 Beispielburg | Bäcker; [[Stammbuch]] |
        | 3 | Maria Probe | Beispielburg |  |  |  |
        ## Notizen
        | 9 | Nicht | in | der | Liste | |
        MD;
        $file = tempnam(sys_get_temp_dir(), 'ahnen');
        file_put_contents($file, $md);

        $this->artisan('ahnen:import-obsidian', ['file' => $file])->assertSuccessful();

        $this->assertSame(3, Person::count());
        $anna = Person::where('surname', 'Muster')->first();
        $franz = Person::where('surname', 'Beispiel')->first();
        $this->assertSame('Franz Joseph', $franz->given_name);
        $this->assertSame(['03.04.1858 (?)', 'Dorf (Stadt)'], [$franz->birth_date, $franz->birth_place]);
        $this->assertSame('nach 09/1916 (?), vor 1920; unklar', $franz->death_date);
        $this->assertSame([null, 'Beispielburg'], [Person::where('surname', 'Probe')->value('birth_date'), Person::where('surname', 'Probe')->value('birth_place')]);
        $this->assertSame($franz->id, $anna->parentFamily->partner1_id);
        $this->assertSame(['06.07.1884', 'Beispielburg'], [$anna->parentFamily->marriage_date, $anna->parentFamily->marriage_place]);
        $this->assertStringContainsString('obsidian://open?vault=', $franz->notes_html);

        // second run must not duplicate
        $this->artisan('ahnen:import-obsidian', ['file' => $file])->assertFailed();
    }

    public function test_accounts_can_only_come_from_the_console(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($panel->hasRegistration(), 'no self-registration');
        $this->assertFalse($panel->hasPasswordReset(), 'no password reset by mail');
        $this->assertFalse($panel->hasEmailVerification());
        $this->assertNotContains(User::class, collect(Filament::getPanel('admin')->getResources())->map(fn (string $resource) => $resource::getModel())->all(), 'no user management in the UI');

        $this->seed();
        $this->assertSame(0, User::count(), 'the seeder must not create a login with a known password');
    }

    public function test_tree_requires_login_and_notes_are_escaped(): void
    {
        $person = Person::create(['given_name' => 'Anna', 'surname' => 'Muster']);

        $this->get('/')->assertRedirect(route('filament.admin.auth.login'));
        $this->patchJson("/people/{$person->id}/notes", ['notes' => 'x'])->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->get('/')->assertOk()->assertSee('Muster');
        $this->patchJson("/people/{$person->id}/notes", ['notes' => '**fett** <script>alert(1)</script>'])
            ->assertOk()
            ->assertJsonPath('notes', '**fett** <script>alert(1)</script>')
            ->assertJsonPath('notes_html', "<p><strong>fett</strong> &lt;script&gt;alert(1)&lt;/script&gt;</p>\n");
    }
}
