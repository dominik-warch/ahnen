<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds nothing on purpose: accounts are created only on the console with `php artisan make:filament-user`,
     * so there is never a login with a known password. Family data comes from `ahnen:import-obsidian`.
     */
    public function run(): void
    {
        //
    }
}
