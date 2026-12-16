<?php

namespace App\Filament\Resources\People\Schemas;

use App\FactStatus;
use App\FactType;
use App\Filament\Resources\Sources\Schemas\SourceForm;
use App\Models\Source;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Data points of a person or family: value, date and place, evidence status and sources.
 * Several entries of the same kind are variants (or, for occupation, residence …, a timeline);
 * the one marked "Hauptwert" is what lists and the tree cards show.
 */
class FactsRepeater
{
    public static function make(bool $forFamily): Section
    {
        return Section::make('Datenpunkte')
            ->description('Mehrere Einträge derselben Art sind Varianten (Schreibweisen, abweichende Urkunden), bei Beruf, Wohnort & Co. eine Zeitleiste. Der Hauptwert erscheint in Listen und auf den Karten. Datum und Ort sind Freitext, auch Zeiträume wie „1885–1890“.')
            ->columnSpanFull()
            ->schema([
                Repeater::make('facts')->hiddenLabel()
                    ->relationship()
                    ->default($forFamily ? [] : [
                        ['type' => FactType::GivenName->value, 'status' => FactStatus::Unchecked->value, 'is_primary' => true],
                        ['type' => FactType::Surname->value, 'status' => FactStatus::Unchecked->value, 'is_primary' => true],
                    ])
                    ->columns(12)
                    ->schema([
                        Select::make('type')->label('Art')->options(FactType::options($forFamily))
                            ->required()->searchable()->live()->columnSpan(3),
                        TextInput::make('value')
                            ->label(fn (Get $get): string => self::type($get('type'))?->isEvent() ? 'Bemerkung' : 'Wert')
                            ->required(fn (Get $get): bool => ! self::type($get('type'))?->isEvent())
                            ->live(onBlur: true)->columnSpan(3),
                        TextInput::make('date')->label('Datum / Zeitraum')->placeholder('z. B. um 1890')
                            ->maxLength(255)->live(onBlur: true)->columnSpan(2),
                        TextInput::make('place')->label('Ort')->maxLength(255)->live(onBlur: true)->columnSpan(3),
                        Toggle::make('is_primary')->label('Hauptwert')->inline(false)->columnSpan(1),
                        ToggleButtons::make('status')->label('Beleg')->options(FactStatus::class)
                            ->default(FactStatus::Unchecked)->required()->inline()->live()->columnSpan(6),
                        Select::make('sources')->label('Quellen')
                            ->relationship('sources', 'title')->multiple()->searchable()->preload()
                            ->getOptionLabelFromRecordUsing(fn (Source $source): string => $source->path)
                            ->createOptionForm(SourceForm::components())->columnSpan(6),
                        TextInput::make('note')->label('Anmerkung')->maxLength(255)->columnSpanFull(),
                    ])
                    ->itemLabel(function (array $state): ?string {
                        $type = self::type($state['type'] ?? null);
                        $status = $state['status'] instanceof FactStatus ? $state['status'] : FactStatus::tryFrom((string) $state['status']);
                        $summary = collect([$state['value'] ?? null, $state['date'] ?? null, $state['place'] ?? null])->filter()->join(' · ');

                        return $type ? trim("{$type->getLabel()}: {$summary}".($status ? " — {$status->getLabel()}" : '')) : null;
                    })
                    ->collapsible()
                    ->collapsed() // the item labels already read like a fact list
                    ->cloneable()
                    ->addActionLabel('Datenpunkt hinzufügen'),
            ]);
    }

    private static function type(FactType|string|null $state): ?FactType
    {
        return $state instanceof FactType ? $state : FactType::tryFrom((string) $state);
    }
}
