<?php

namespace App\Filament\Resources\Sources\RelationManagers;

use App\Filament\Resources\Sources\Schemas\SourceForm;
use App\Filament\Resources\Sources\SourceResource;
use App\Models\Fact;
use App\Models\Source;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Pages of a book, entries of a register …: quick to add one after another, with who is on them. */
class ChildrenRelationManager extends RelationManager
{
    protected static string $relationship = 'children';

    protected static ?string $title = 'Unterquellen (Seiten, Einträge …)';

    protected static ?string $modelLabel = 'Unterquelle';

    protected static ?string $pluralModelLabel = 'Unterquellen';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components(SourceForm::components(withParent: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('facts.subject')->withCount('children'))
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->label('Titel')->searchable()->sortable(),
                TextColumn::make('people')->label('Personen')
                    ->state(fn (Source $record): array => $record->facts
                        ->map(fn (Fact $fact): string => str($fact->title)->before(' — ')->toString())
                        ->unique()->values()->all())
                    ->listWithLineBreaks()->limitList(5)->expandableLimitedList(),
                TextColumn::make('children_count')->label('Unterquellen'),
            ])
            ->headerActions([
                CreateAction::make()->label('Unterquelle anlegen')->createAnother(),
            ])
            ->recordActions([
                EditAction::make()->url(fn (Source $record): string => SourceResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
