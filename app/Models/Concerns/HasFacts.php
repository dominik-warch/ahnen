<?php

namespace App\Models\Concerns;

use App\FactStatus;
use App\FactType;
use App\Models\Fact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Data points with variants. The model's own columns listed in CACHED_FACTS hold a field of each
 * type's primary data point as a cache; facts are the source of truth.
 *
 * @mixin Model
 */
trait HasFacts
{
    public static function bootHasFacts(): void
    {
        static::deleting(fn (Model $model) => $model->facts()->delete());
    }

    public function facts(): MorphMany
    {
        return $this->morphMany(Fact::class, 'subject');
    }

    /** The one marked primary, else anything not disproven: on a timeline the latest, otherwise the oldest entry. */
    public function primaryFact(FactType $type): ?Fact
    {
        return $this->facts
            ->filter(fn (Fact $fact): bool => $fact->type === $type)
            ->sortBy(fn (Fact $fact): array => [
                $fact->is_primary ? 0 : 1,
                $fact->status === FactStatus::Disproven ? 1 : 0,
                $type->isTimeline() ? -($fact->sort_year ?? 0) : 0,
                $fact->id,
            ])
            ->first();
    }

    public function syncFactColumns(): void
    {
        $this->load('facts');
        foreach (static::CACHED_FACTS as $column => [$type, $field]) {
            $this->{$column} = $this->primaryFact(FactType::from($type))?->{$field};
        }
        $this->saveQuietly();
    }

    /**
     * Adds primary, unchecked data points, skipping those with nothing in them.
     *
     * @param  list<array{type: string, value?: ?string, date?: ?string, place?: ?string}>  $facts
     */
    public function addFacts(array $facts): void
    {
        foreach ($facts as $fact) {
            if (filled($fact['value'] ?? null) || filled($fact['date'] ?? null) || filled($fact['place'] ?? null)) {
                $this->facts()->create($fact + ['is_primary' => true]);
            }
        }
    }
}
