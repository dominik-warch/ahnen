<?php

namespace App\Filament\Resources\Families\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FamiliesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('partner1.surname')->label('Partner 1')
                    ->formatStateUsing(fn ($record) => $record->partner1?->name)->searchable(['given_name', 'surname']),
                TextColumn::make('partner2.surname')->label('Partner 2')
                    ->formatStateUsing(fn ($record) => $record->partner2?->name)->searchable(['given_name', 'surname']),
                TextColumn::make('marriage_date')->label('Heirat'),
                TextColumn::make('marriage_place')->label('Heiratsort'),
                TextColumn::make('children_count')->counts('children')->label('Kinder'),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
