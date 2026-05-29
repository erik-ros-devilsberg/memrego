<?php

use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\UserStoryController;
use App\Http\Controllers\Api\WhoamiController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/whoami', WhoamiController::class)->name('api.whoami');

    Route::get('/projects', [ProjectController::class, 'index'])->name('api.projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('api.projects.store');
    Route::get('/projects/{project:slug}', [ProjectController::class, 'show'])->name('api.projects.show');
    Route::patch('/projects/{project:slug}', [ProjectController::class, 'update'])->name('api.projects.update');
    Route::delete('/projects/{project:slug}', [ProjectController::class, 'destroy'])->name('api.projects.destroy');

    // Stories nested under a project; the project binds by its slug route key,
    // the story binds by slug scoped to that project's stories() relation.
    Route::apiResource('projects.stories', UserStoryController::class)
        ->scoped(['story' => 'slug']);
});
