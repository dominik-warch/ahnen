<?php

use App\Http\Controllers\SourceFileController;
use App\Http\Controllers\TreeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/', [TreeController::class, 'show'])->name('tree');
    Route::patch('/people/{person}/notes', [TreeController::class, 'updateNotes'])->name('people.notes');
    Route::put('/people/{person}/facts', [TreeController::class, 'updateFacts'])->name('people.facts');
    Route::put('/families/{family}/facts', [TreeController::class, 'updateFamilyFacts'])->name('families.facts');
    Route::post('/sources', [TreeController::class, 'storeSource'])->name('sources.store');
    Route::get('/sources/{source}/file', SourceFileController::class)->name('sources.file');
});
