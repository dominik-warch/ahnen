<?php

namespace App\Models;

use App\FactStatus;
use App\FactType;
use Database\Factories\FactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** One genealogical data point (or one variant of it) of a person or family. */
class Fact extends Model
{
    /** @use HasFactory<FactFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => FactType::class,
            'status' => FactStatus::class,
            'is_primary' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Fact $fact) {
            preg_match('/\b(1\d{3}|20\d{2})\b/', (string) $fact->date, $year);
            $fact->sort_year = isset($year[1]) ? (int) $year[1] : null;
        });
        // keep the subject's cached columns (people.surname, …) on the current primary value
        static::saved(fn (Fact $fact) => $fact->subject?->syncFactColumns());
        static::deleted(fn (Fact $fact) => $fact->subject?->syncFactColumns());
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function sources(): BelongsToMany
    {
        return $this->belongsToMany(Source::class);
    }

    /** "Klempner · 1890 · Köln-Ehrenfeld" */
    public function getSummaryAttribute(): string
    {
        return collect([$this->value, $this->date, $this->place])->filter()->join(' · ');
    }

    /** "Franz Joseph Visca — Beruf: Klempner · 1890 · Köln-Ehrenfeld" */
    public function getTitleAttribute(): string
    {
        $subject = $this->subject instanceof Family ? $this->subject->label : $this->subject?->name;

        return "{$subject} — {$this->type->getLabel()}: {$this->summary}";
    }
}
