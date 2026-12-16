<?php

namespace App\Filament\Resources\Families\Schemas;

use App\Filament\Resources\People\Schemas\FactsRepeater;
use App\Models\Person;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class FamilyForm
{
    public static function configure(Schema $schema): Schema
    {
        $people = fn () => Person::orderBy('surname')->orderBy('given_name')->get()
            ->mapWithKeys(fn (Person $p) => [$p->id => $p->name.($p->birth_date ? " (* {$p->birth_date})" : '')]);

        return $schema
            ->columns(2)
            ->components([
                Select::make('partner1_id')->label('Partner 1')->options($people)->searchable(),
                Select::make('partner2_id')->label('Partner 2')->options($people)->searchable(),
                FactsRepeater::make(forFamily: true),
                MarkdownEditor::make('notes')->label('Notizen')->columnSpanFull(),
            ]);
    }
}
