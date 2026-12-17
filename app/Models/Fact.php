<?php

namespace App\Models;

use App\FactStatus;
use App\FactType;
use Database\Factories\FactFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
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

    /** Every word of the search somewhere: in value, date or place, or in the name of the person or of a partner of the family. */
    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        foreach (preg_split('/\s+/u', trim($search), flags: PREG_SPLIT_NO_EMPTY) as $word) {
            $like = "%{$word}%";
            // the primary name, or any spelling of it a source used ("Viska" for Visca)
            $named = fn (Builder $person): Builder => $person->whereAny(['given_name', 'surname'], 'like', $like)
                ->orWhereHas('facts', fn (Builder $name): Builder => $name->whereIn('type', [FactType::GivenName, FactType::Surname])->where('value', 'like', $like));
            $query->where(fn (Builder $fact): Builder => $fact
                ->whereAny(['value', 'date', 'place'], 'like', $like)
                ->orWhereHasMorph('subject', Person::class, $named)
                ->orWhereHasMorph('subject', Family::class, fn (Builder $family): Builder => $family->whereHas('partner1', $named)->orWhereHas('partner2', $named)));
        }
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
