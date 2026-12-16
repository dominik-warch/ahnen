<?php

namespace App\Filament\Resources\Sources\Tables;

use App\Models\Source;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SourcesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->label('Titel')->searchable()->sortable()
                    ->description(fn (Source $record): ?string => str($record->description)->limit(80)->toString() ?: null),
                TextColumn::make('parent.title')->label('Gehört zu')
                    ->formatStateUsing(fn (Source $record): string => $record->parent->path)->toggleable(),
                TextColumn::make('children_count')->label('Unterquellen')->counts('children')->sortable()->toggleable(),
                TextColumn::make('url')->label('Link')->limit(40)->url(fn (Source $record): ?string => $record->url, true)->toggleable(),
                IconColumn::make('file_path')->label('Datei')->boolean()->getStateUsing(fn (Source $record): bool => filled($record->file_path)),
                TextColumn::make('facts_count')->label('Datenpunkte')->counts('facts')->sortable(),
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
