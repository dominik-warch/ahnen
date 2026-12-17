<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How well it is backed that partner1 / partner2 of the parent family are this person's parents (a FactStatus). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('parent1_status')->nullable()->after('parent_family_id');
            $table->string('parent2_status')->nullable()->after('parent1_status');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['parent1_status', 'parent2_status']);
        });
    }
};
