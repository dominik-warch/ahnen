<?php

namespace App\Providers;

use App\Models\Family;
use App\Models\Person;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // short, rename-proof names in facts.subject_type
        Relation::enforceMorphMap(['person' => Person::class, 'family' => Family::class]);

        // source scans may be up to 20 MB (SourceForm); Livewire's temporary uploads stop at 12 MB by default
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:20480']]);
    }
}
