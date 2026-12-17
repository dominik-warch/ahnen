<?php

namespace App\Filament\Resources\People\Tables;

use App\FactType;
use App\Models\Person;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PeopleTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('surname')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('facts')) // for the evidence icons
            ->columns([
                TextColumn::make('surname')->label('Nachname')->searchable()->sortable(),
                TextColumn::make('given_name')->label('Vornamen')->searchable()->sortable(),
                self::withStatus(TextColumn::make('birth_date')->label('Geburt')->description(fn ($record) => $record->birth_place), FactType::Birth),
                self::withStatus(TextColumn::make('death_date')->label('Tod')->description(fn ($record) => $record->death_place), FactType::Death),
                self::withStatus(TextColumn::make('occupation')->label('Beruf')->toggleable(), FactType::Occupation),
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

    /** The shown value's evidence (Belegt, Indiz, …) as an icon after it, named in the tooltip. */
    private static function withStatus(TextColumn $column, FactType $type): TextColumn
    {
        $status = fn (Person $record) => $record->primaryFact($type)?->status;

        return $column->iconPosition(IconPosition::After)
            ->icon(fn (Person $record) => $status($record)?->getIcon())
            ->iconColor(fn (Person $record) => $status($record)?->getColor())
            ->tooltip(fn (Person $record) => $status($record)?->getLabel());
    }
}
