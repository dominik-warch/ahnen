<?php

namespace App\Models;

use App\Models\Concerns\HasFacts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Family extends Model
{
    use HasFacts;

    /**
     * Columns that cache a field of the primary data point of a type.
     *
     * @var array<string, array{0: string, 1: 'value'|'date'|'place'}>
     */
    public const CACHED_FACTS = [
        'marriage_date' => ['marriage', 'date'],
        'marriage_place' => ['marriage', 'place'],
    ];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // a replaced parent does not inherit the evidence that was given for the one before
        static::saved(function (Family $family): void {
            foreach (['partner1_id' => 'parent1_status', 'partner2_id' => 'parent2_status'] as $partner => $status) {
                if ($family->wasChanged($partner)) {
                    $family->children()->update([$status => null]);
                }
            }
        });
    }

    public function partner1(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'partner1_id');
    }

    public function partner2(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'partner2_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Person::class, 'parent_family_id');
    }

    public function getLabelAttribute(): string
    {
        return collect([$this->partner1?->name, $this->partner2?->name])->filter()->join(' ⚭ ') ?: "Familie #{$this->id}";
    }
}
