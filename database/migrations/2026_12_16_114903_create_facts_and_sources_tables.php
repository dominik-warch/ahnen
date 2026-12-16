<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data points with variants, evidence status and sources. A data point has a value, a date and a place
     * (all free text, any may be empty): an event like a birth is date + place, an attribute like an
     * occupation is value + when + where. The old value columns on people/families stay as a cache of each
     * type's primary data point (kept in sync by the Fact model), so lists can sort and search.
     */
    public function up(): void
    {
        // sources nest: a page belongs to a book, a record to a register, a register to an archive
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('sources')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->timestamps();
        });

        Schema::create('facts', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('type');
            $table->text('value')->nullable();
            $table->string('date')->nullable();
            $table->string('place')->nullable();
            $table->unsignedSmallInteger('sort_year')->nullable(); // first year in date, for timelines
            $table->string('status')->default('unchecked');
            $table->boolean('is_primary')->default(false);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('fact_source', function (Blueprint $table) {
            $table->foreignId('fact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->constrained()->cascadeOnDelete();
            $table->primary(['fact_id', 'source_id']);
        });

        // existing values become each type's primary data point; date and place columns join into one event
        $fromColumns = [
            'person' => ['people', [
                'given_name' => ['value' => 'given_name'],
                'surname' => ['value' => 'surname'],
                'occupation' => ['value' => 'occupation'],
                'birth' => ['date' => 'birth_date', 'place' => 'birth_place'],
                'death' => ['date' => 'death_date', 'place' => 'death_place'],
            ]],
            'family' => ['families', [
                'marriage' => ['date' => 'marriage_date', 'place' => 'marriage_place'],
            ]],
        ];
        $now = now();
        foreach ($fromColumns as $subjectType => [$table, $types]) {
            DB::table($table)->orderBy('id')->each(function (object $row) use ($subjectType, $types, $now) {
                foreach ($types as $type => $fields) {
                    $values = array_map(fn (string $column) => $row->{$column}, $fields);
                    if (! array_filter($values, 'filled')) {
                        continue;
                    }
                    preg_match('/\b(1\d{3}|20\d{2})\b/', (string) ($values['date'] ?? ''), $year);
                    DB::table('facts')->insert($values + [
                        'subject_type' => $subjectType,
                        'subject_id' => $row->id,
                        'type' => $type,
                        'sort_year' => $year[1] ?? null,
                        'status' => 'unchecked',
                        'is_primary' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fact_source');
        Schema::dropIfExists('facts');
        Schema::dropIfExists('sources');
    }
};
