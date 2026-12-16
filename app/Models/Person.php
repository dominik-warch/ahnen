<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Person extends Model
{
    protected $guarded = ['id'];

    public function parentFamily(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'parent_family_id');
    }

    public function getNameAttribute(): string
    {
        return trim("{$this->given_name} {$this->surname}") ?: '(unbekannt)';
    }

    /** Markdown → HTML; Obsidian [[Wikilinks]] open the note in the vault. */
    public function getNotesHtmlAttribute(): string
    {
        $vault = rawurlencode(config('services.obsidian.vault'));
        $md = preg_replace_callback('/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/', fn ($m) => '['.($m[2] ?? $m[1]).'](obsidian://open?vault='.$vault.'&file='.rawurlencode($m[1]).')', (string) $this->notes);

        return (string) Str::markdown($md, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }
}
