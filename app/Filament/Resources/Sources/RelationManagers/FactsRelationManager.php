<?php

namespace App\Filament\Resources\Sources\RelationManagers;

use App\Models\Fact;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** The data points this source backs, across people and families. */
class FactsRelationManager extends RelationManager
{
    protected static string $relationship = 'facts';

    protected static ?string $title = 'Belegte Datenpunkte';

    protected static ?string $modelLabel = 'Datenpunkt';

    protected static ?string $pluralModelLabel = 'Datenpunkte';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('subject'))
            ->recordTitle(fn (Fact $record): string => $record->title)
            ->columns([
                TextColumn::make('subject')->label('Person / Familie')
                    ->formatStateUsing(fn (Fact $record): string => str($record->title)->before(' — ')->toString()),
                TextColumn::make('type')->label('Art'),
                TextColumn::make('value')->label('Wert')->searchable(),
                TextColumn::make('date')->label('Datum')->searchable(),
                TextColumn::make('place')->label('Ort')->searchable(),
                TextColumn::make('status')->label('Beleg')->badge(),
            ])
            ->headerActions([
                AttachAction::make()
                    // own search instead of Filament's column search: it also looks in the person's or partners' names
                    ->recordSelectOptionsQuery(fn (Builder $query, ?string $search): Builder => $query->with('subject')
                        ->when(filled($search), fn (Builder $query): Builder => $query->matching($search)))
                    ->multiple(),
            ])
            ->recordActions([
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }
}
