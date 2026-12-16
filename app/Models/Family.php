<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Family extends Model
{
    protected $guarded = ['id'];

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
