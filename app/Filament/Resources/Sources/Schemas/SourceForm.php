<?php

namespace App\Filament\Resources\Sources\Schemas;

use App\Models\Source;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class SourceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components(self::components());
    }

    /**
     * Also used to create a source on the fly from a data point, and (without the parent) a page inside a book.
     *
     * @return list<Component>
     */
    public static function components(bool $withParent = true): array
    {
        return array_values(array_filter([
            $withParent ? Select::make('parent_id')->label('Gehört zu')
                ->helperText('z. B. eine Seite gehört zum Adressbuch, ein Registereintrag zum Register')
                ->relationship('parent', 'title', modifyQueryUsing: fn (Builder $query, ?Source $record) => $record
                    ? $query->whereKeyNot([$record->id, ...$record->descendantIds()])
                    : $query)
                ->getOptionLabelFromRecordUsing(fn (Source $source): string => $source->path)
                ->searchable()->preload()->columnSpanFull() : null,
            TextInput::make('title')->label('Titel')->required()->maxLength(255)
                ->placeholder('z. B. Adressbuch Köln 1890 oder S. 412'),
            TextInput::make('url')->label('Link')->url()->maxLength(2048),
            Textarea::make('description')->label('Inhalt / Beschreibung')->rows(5)->columnSpanFull(),
            FileUpload::make('file_path')->label('Datei (PDF oder Bild)')
                ->disk('local')->directory('sources')->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif']) // no SVG: it would run scripts when opened
                ->maxSize(20 * 1024) // in KB; Livewire's own upload limit is raised to match in AppServiceProvider
                ->storeFileNamesIn('file_name')->preventFilePathTampering()
                ->downloadable()->openable()->columnSpanFull(),
        ]));
    }
}
