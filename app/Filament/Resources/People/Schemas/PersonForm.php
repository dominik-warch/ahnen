<?php

namespace App\Filament\Resources\People\Schemas;

use App\Models\Family;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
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
                        ->searchable(),
                ]),
                FactsRepeater::make(forFamily: false),
                MarkdownEditor::make('notes')->label('Notizen')->columnSpanFull(),
            ]);
    }
}
