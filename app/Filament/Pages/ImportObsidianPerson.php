<?php

namespace App\Filament\Pages;

use App\FactStatus;
use App\FactType;
use App\Filament\Resources\People\PersonResource;
use App\Models\Person;
use App\ObsidianPersonImporter;
use App\ObsidianPersonNote;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Imports one person note from the Obsidian vault. Nothing is saved until "Übernehmen": the note is read
 * into a form where every data point can be ticked, corrected or left out, and the person, parents,
 * children and partner families are matched (or created) by choice.
 */
class ImportObsidianPerson extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static ?string $navigationLabel = 'Import aus Obsidian';

    protected static ?string $title = 'Person aus Obsidian importieren';

    protected static ?int $navigationSort = 10;

    protected Width|string|null $maxContentWidth = Width::Full;

    /** @var array<string, mixed> the parsed note; the form's fact rows are in its order */
    public array $note = [];

    /** @var array<string, int> link => person found only by a similar spelling: marked in the form, never ticked */
    public array $similar = [];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        $people = fn (): array => ObsidianPersonImporter::personOptions();
        $loaded = fn (): bool => filled($this->note);

        return $schema->statePath('data')->components([
            Section::make('Notiz')
                ->description('Eine Personen-Notiz aus dem Vault (Ahnenforschung/Personen/*.md). Gespeichert wird erst mit „Übernehmen“.')
                ->schema([
                    FileUpload::make('file')->label('Markdown-Datei')->storeFiles(false)->dehydrated(false)
                        ->maxSize(1024)->live()->afterStateUpdated(fn ($state) => $this->analyze($state)),
                ]),

            Section::make('Person')->visible($loaded)->columns(2)
                ->description(fn (): string => ($this->note['title'] ?? '').(filled($this->note['short'] ?? null) ? ' — '.$this->note['short'] : ''))
                ->schema([
                    Select::make('person_id')->label('Übernehmen in')->required()->searchable()->live()
                        ->helperText(fn (Get $get): ?string => $this->similarHint($this->note['title'] ?? null, $get('person_id')))
                        ->options(fn (): array => ['new' => 'Neue Person anlegen'] + $people()),
                    Select::make('sex')->label('Geschlecht')->options(['m' => 'männlich', 'f' => 'weiblich'])
                        ->visible(fn (Get $get): bool => $get('person_id') === 'new'),
                ]),

            Section::make('Eltern')->visible(fn (): bool => filled($this->note['parents'] ?? []))->columns(3)
                ->description(fn (): string => 'Laut Notiz: '.collect($this->note['parents'] ?? [])
                    ->map(fn (array $p): string => $p['link'].($p['status'] ? ' ('.FactStatus::from($p['status'])->getLabel().')' : ''))
                    ->join(' ⚭ '))
                ->schema([
                    Select::make('father_id')->label('Elternteil 1')->options($people)->searchable()->live()
                        ->helperText(fn (Get $get): ?string => $this->similarHint($this->note['parents'][0]['link'] ?? null, $get('father_id'))),
                    Select::make('mother_id')->label('Elternteil 2')->options($people)->searchable()->live()
                        ->helperText(fn (Get $get): ?string => $this->similarHint($this->note['parents'][1]['link'] ?? null, $get('mother_id'))),
                    Toggle::make('set_parents')->label('Als Elternfamilie verknüpfen')->inline(false)
                        ->helperText('Findet oder legt die Familie der beiden an. Eine bestehende Elternfamilie mit diesen Eltern bleibt.'),
                ]),

            Section::make('Datenpunkte')->visible($loaded)
                ->description('Angehakt wird übernommen. Werte lassen sich vor dem Übernehmen korrigieren. Quellen samt Unterquellen werden angelegt oder wiederverwendet.')
                ->schema([
                    Toggle::make('replace_unsourced')->label('Ungeprüfte Einträge ohne Quelle derselben Art ersetzen (z. B. aus der Ahnenliste)'),
                    $this->factRows('facts', forFamily: false),
                ]),

            Section::make('Familien')->visible(fn (): bool => filled($this->note['families'] ?? []))
                ->schema([
                    Repeater::make('families')->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)
                        ->itemLabel(fn (array $state): string => '⚭ '.($state['partner_name'] ?? ''))
                        ->schema([
                            TextInput::make('partner_name')->hidden(),
                            Select::make('partner_id')->label('Partner/in in der Datenbank')->options($people)->searchable()->live()
                                ->helperText(fn (Get $get): string => trim($this->similarHint($get('partner_name'), $get('partner_id')).' Leer lassen für „unbekannt“. Die Familie wird gefunden oder angelegt.')),
                            $this->factRows('facts', forFamily: true),
                        ]),
                ]),

            Section::make('Kinder')->visible(fn (): bool => filled($this->note['children'] ?? []))
                ->description('Angehakte Kinder werden an die Familie mit dem gewählten anderen Elternteil gehängt. Bei mehreren Ehen sagt die Notiz nicht, welches Kind aus welcher; Kinder, die schon Eltern haben, bleiben, wie sie sind.')
                ->schema([
                    Repeater::make('children')->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)->compact()
                        ->table([
                            TableColumn::make('✓')->width('3rem'),
                            TableColumn::make('Laut Notiz'),
                            TableColumn::make('Person in der Datenbank'),
                            TableColumn::make('Anderer Elternteil'),
                        ])
                        ->schema([
                            Checkbox::make('import')->hiddenLabel(),
                            TextInput::make('child_name')->hiddenLabel()->readOnly()->dehydrated(false)
                                ->suffix(fn (Get $get, ?string $state): ?string => $this->isSimilarChoice($state, $get('child_id')) ? 'ähnlich' : null),
                            Select::make('child_id')->hiddenLabel()->options($people)->searchable()->live(),
                            Select::make('partner_id')->hiddenLabel()->options($people)->searchable()->placeholder('unbekannt'),
                        ]),
                ]),

            Section::make('Notizen')->visible($loaded)
                ->schema([
                    Toggle::make('append_notes')->label('An die Notizen der Person anhängen'),
                    Textarea::make('notes_text')->hiddenLabel()->rows(6),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('import')
                ->footer([
                    Actions::make([
                        Action::make('import')->label('Übernehmen')->submit('import')->visible(fn (): bool => filled($this->note)),
                    ]),
                ]),
        ]);
    }

    public function import(): void
    {
        $person = (new ObsidianPersonImporter)->apply($this->note, $this->form->getState());

        Notification::make()->success()->title("{$person->name} übernommen")->send();
        $this->redirect(PersonResource::getUrl('edit', ['record' => $person]));
    }

    private function factRows(string $name, bool $forFamily): Repeater
    {
        return Repeater::make($name)->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)
            ->compact()
            ->table([
                TableColumn::make('✓')->width('3rem'),
                TableColumn::make('Art')->width('11rem'),
                TableColumn::make('Wert'),
                TableColumn::make('Datum')->width('10rem'),
                TableColumn::make('Ort')->width('12rem'),
                TableColumn::make('Beleg')->width('9rem'),
                TableColumn::make('Quelle'),
                TableColumn::make('Anmerkung'),
            ])
            ->schema([
                Checkbox::make('import')->hiddenLabel(),
                Select::make('type')->hiddenLabel()->options(FactType::options($forFamily))
                    ->required(fn (Get $get): bool => (bool) $get('import')),
                TextInput::make('value')->hiddenLabel(),
                TextInput::make('date')->hiddenLabel(),
                TextInput::make('place')->hiddenLabel(),
                Select::make('status')->hiddenLabel()->options(FactStatus::class)->required()->selectablePlaceholder(false),
                TextInput::make('source')->hiddenLabel()->readOnly()->dehydrated(false)
                    ->extraInputAttributes(fn (?string $state): array => ['title' => (string) $state]),
                TextInput::make('note')->hiddenLabel(),
            ]);
    }

    /** Reads the uploaded note and proposes the form: matches people by name, ticks what the note ticks. */
    private function analyze(mixed $state): void
    {
        $file = is_array($state) ? Arr::first($state) : $state;
        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }
        if (strtolower($file->getClientOriginalExtension()) !== 'md') {
            Notification::make()->danger()->title('Bitte eine .md-Datei wählen')->send();

            return;
        }

        $this->note = ObsidianPersonNote::parse($file->get());
        if (! $this->note['title']) {
            $this->note = [];
            Notification::make()->danger()->title('Keine Überschrift „# Name (Jahr)“ gefunden')->send();

            return;
        }

        $rows = fn (array $facts): array => array_map(fn (array $fact): array => [
            'import' => $fact['checked'],
            'type' => $fact['type'],
            'value' => $fact['value'],
            'date' => $fact['date'],
            'place' => $fact['place'],
            'status' => $fact['status'],
            'source' => implode(' · ', array_map(ObsidianPersonImporter::sourceLabel(...), $fact['sources'])),
            'note' => $fact['note'],
        ], $facts);
        // a stored spelling, else a similar one, remembered so the form marks it and ticks nothing on it
        $this->similar = [];
        $find = function (?string $link): ?int {
            $id = ObsidianPersonImporter::suggestPersonId($link);
            if (! $id && ($id = ObsidianPersonImporter::similarPersonId($link))) {
                $this->similar[$link] = $id;
            }

            return $id;
        };
        $similar = fn (?string $link): bool => isset($this->similar[$link]);
        // the person and a partner have no tick of their own: choosing them imports, so a similar one is only named
        $exact = fn (?string $link): ?int => ($id = $find($link)) && ! $similar($link) ? $id : null;
        [$father, $mother] = array_pad(array_map(fn (array $p): ?int => $find($p['link']), $this->note['parents']), 2, null);
        $kekule = $this->note['kekule'];
        // the other parent is only clear with a single partner; one the database lacks would give a half family
        $partners = $this->note['partners'];
        $otherParent = count($partners) === 1 ? $find($partners[0]) : null;

        $this->form->fill([
            'person_id' => $exact($this->note['title']) ?? 'new',
            'sex' => $kekule > 1 ? ($kekule % 2 === 0 ? 'm' : 'f') : null,
            'father_id' => $father,
            'mother_id' => $mother,
            // only when every parent in the note was found, with the right years: a half match would link the wrong family
            'set_parents' => $this->note['parents'] && collect($this->note['parents'])->every(
                fn (array $parent, int $i): bool => ! $similar($parent['link']) && ObsidianPersonImporter::fitsLink(Person::find([$father, $mother][$i] ?? null), $parent['link'])
            ),
            'replace_unsourced' => true,
            'facts' => $rows($this->note['facts']),
            'families' => array_map(fn (array $family): array => [
                'partner_name' => $family['partner'],
                'partner_id' => $exact($family['partner']),
                'facts' => $rows($family['facts']),
            ], $this->note['families']),
            'children' => array_map(function (string $link) use ($partners, $otherParent, $find, $similar): array {
                $child = Person::find($find($link));

                return [
                    'import' => ! $similar($link) && ObsidianPersonImporter::fitsLink($child, $link) && ! $child->parent_family_id && ($partners === [] || ($otherParent && ! $similar($partners[0]))),
                    'child_name' => $link,
                    'child_id' => $child?->id,
                    'partner_id' => $otherParent,
                ];
            }, $this->note['children']),
            'append_notes' => true,
            'notes_text' => trim(implode("\n\n", array_filter([
                filled($this->note['short']) ? "**Kurz:** {$this->note['short']}" : null,
                $this->note['open'] ? "**Offen:**\n".implode("\n", array_map(fn (string $o): string => "- {$o}", $this->note['open'])) : null,
                "Obsidian: [[{$this->note['title']}]]",
            ]))),
        ]);
    }

    /** Whether the person chosen for a link is the one found only by a similar spelling. */
    private function isSimilarChoice(?string $link, mixed $chosen): bool
    {
        return isset($this->similar[$link]) && (int) $chosen === $this->similar[$link];
    }

    /** Marks a choice made by a similar spelling; names the similar person while nobody is chosen yet. */
    private function similarHint(?string $link, mixed $chosen): ?string
    {
        if ($this->isSimilarChoice($link, $chosen)) {
            return '≈ Nur ähnlich geschrieben – bitte prüfen, ob es dieselbe Person ist.';
        }
        $person = isset($this->similar[$link]) && in_array($chosen, [null, '', 'new'], true) ? Person::find($this->similar[$link]) : null;

        return $person ? '≈ Ähnlich geschrieben in der Datenbank: '.ObsidianPersonImporter::personLabel($person).' – bei Bedarf auswählen.' : null;
    }
}
