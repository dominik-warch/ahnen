<?php

namespace App\Filament\Resources\People\Tables;

use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PeopleTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('surname')
            ->columns([
                TextColumn::make('surname')->label('Nachname')->searchable()->sortable(),
                TextColumn::make('given_name')->label('Vornamen')->searchable()->sortable(),
                TextColumn::make('birth_date')->label('Geburt')->description(fn ($record) => $record->birth_place),
                TextColumn::make('death_date')->label('Tod')->description(fn ($record) => $record->death_place),
                TextColumn::make('occupation')->label('Beruf')->toggleable(),
                TextColumn::make('parentFamily.label')->label('Kind von')->toggleable(),
            ])
            ->recordActions([
                Action::make('tree')->label('Baum')->icon('heroicon-o-share')
                    ->url(fn ($record) => route('tree', ['p' => $record->id])),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
