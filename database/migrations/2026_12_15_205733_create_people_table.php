<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Dates are free text on purpose: genealogy data is fuzzy ("nach 09/1916 (?)", "um 1797").
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('given_name')->nullable();
            $table->string('surname')->nullable();
            $table->char('sex', 1)->nullable(); // m | f
            $table->string('birth_date')->nullable();
            $table->string('birth_place')->nullable();
            $table->string('death_date')->nullable();
            $table->string('death_place')->nullable();
            $table->string('occupation')->nullable();
            $table->text('notes')->nullable(); // markdown
            $table->timestamps();
        });

        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner1_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('partner2_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('marriage_date')->nullable();
            $table->string('marriage_place')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('people', function (Blueprint $table) {
            $table->foreignId('parent_family_id')->nullable()->after('id')->constrained('families')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('people', fn (Blueprint $table) => $table->dropConstrainedForeignId('parent_family_id'));
        Schema::dropIfExists('families');
        Schema::dropIfExists('people');
    }
};
