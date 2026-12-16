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
    }
}
