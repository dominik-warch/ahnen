<?php

namespace App\Filament\Resources\People\Schemas;

use App\FactStatus;
use App\Models\Family;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class PersonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Person')->columns(2)->columnSpanFull()->schema([
                    Select::make('sex')->label('Geschlecht')->options(['m' => 'männlich', 'f' => 'weiblich']),
                    Select::make('parent_family_id')->label('Kind von')
                        ->options(fn () => Family::with('partner1', 'partner2')->get()->pluck('label', 'id'))
                        ->searchable()->live(),
                    self::parentStatus('parent1_status', 'partner1', 'Elternteil 1'),
                    self::parentStatus('parent2_status', 'partner2', 'Elternteil 2'),
                ]),
                FactsRepeater::make(forFamily: false),
                MarkdownEditor::make('notes')->label('Notizen')->columnSpanFull(),
            ]);
    }

    /** How well it is backed that this partner of the parent family is a parent, labelled with their name. */
    private static function parentStatus(string $name, string $partner, string $fallback): Select
    {
        return Select::make($name)->options(FactStatus::class)
            ->label(fn (Get $get): string => 'Beleg: '.(Family::find($get('parent_family_id'))?->{$partner}?->name ?? $fallback))
            ->visible(fn (Get $get): bool => filled($get('parent_family_id')));
    }
}
