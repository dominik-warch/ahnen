<?php

namespace App\Models;

use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A record, document or web page that backs data points, optionally with an uploaded file.
 * Sources nest: data points usually cite the most specific level (a page), which belongs to a book.
 */
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updated(function (Source $source) {
            if ($source->wasChanged('file_path') && $source->getOriginal('file_path')) {
                Storage::disk('local')->delete($source->getOriginal('file_path'));
            }
        });
        static::deleted(fn (Source $source) => $source->file_path && Storage::disk('local')->delete($source->file_path));
    }

    public function facts(): BelongsToMany
    {
        return $this->belongsToMany(Fact::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Source::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Source::class, 'parent_id');
    }

    /** "Adressbuch Köln 1890 › S. 412" */
    public function getPathAttribute(): string
    {
        $titles = [];
        for ($source = $this, $depth = 0; $source && $depth < 10; $source = $source->parent, $depth++) { // depth guards a loop in bad data
            array_unshift($titles, $source->title);
        }

        return implode(' › ', $titles);
    }

    /** The nearest web link up the path: a page of a digitised book usually has none of its own, its book has. */
    public function getWebUrlAttribute(): ?string
    {
        for ($source = $this, $depth = 0; $source && $depth < 10; $source = $source->parent, $depth++) {
            if (preg_match('#^https?://#i', (string) $source->url)) {
                return $source->url;
            }
        }

        return null;
    }

    /** @return list<int> ids of all sources below this one, so it cannot become its own ancestor */
    public function descendantIds(): array
    {
        return $this->children->flatMap(fn (Source $child): array => [$child->id, ...$child->descendantIds()])->all();
    }
}
