<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Family;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PersonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Person')->columns(3)->columnSpanFull()->schema([
                    TextInput::make('given_name')->label('Vornamen'),
                    TextInput::make('surname')->label('Nachname'),
                    Select::make('sex')->label('Geschlecht')->options(['m' => 'männlich', 'f' => 'weiblich']),
                    TextInput::make('birth_date')->label('Geburt / Taufe')->placeholder('z. B. 03.04.1858 (?)'),
                    TextInput::make('birth_place')->label('Geburtsort'),
                    TextInput::make('occupation')->label('Beruf'),
                    TextInput::make('death_date')->label('Tod'),
                    TextInput::make('death_place')->label('Sterbeort'),
                    Select::make('parent_family_id')->label('Kind von')
                        ->options(fn () => Family::with('partner1', 'partner2')->get()->pluck('label', 'id'))
                        ->searchable(),
                ]),
                MarkdownEditor::make('notes')->label('Notizen')->columnSpanFull(),
            ]);
    }
}
