<?php

use App\Http\Controllers\TreeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/', [TreeController::class, 'show'])->name('tree');
    Route::patch('/people/{person}/notes', [TreeController::class, 'updateNotes'])->name('people.notes');
});
