<?php

use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\SprintController;
use App\Http\Controllers\Api\SubmissionController;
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

    // Sprints nested under a project. Only the actions the story asks for
    // (no destroy) plus the dedicated approve/cancel transitions.
    Route::scopeBindings()->group(function () {
        Route::get('/projects/{project:slug}/sprints', [SprintController::class, 'index']);
        Route::post('/projects/{project:slug}/sprints', [SprintController::class, 'store']);
        Route::get('/projects/{project:slug}/sprints/{sprint:slug}', [SprintController::class, 'show']);
        Route::match(['put', 'patch'], '/projects/{project:slug}/sprints/{sprint:slug}', [SprintController::class, 'update']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/approve', [SprintController::class, 'approve']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/cancel', [SprintController::class, 'cancel']);

        // Intake submissions nested under a project; {submission} binds by id
        // scoped to the project's submissions() relation. Capture only — no
        // triage (promote/decline) and no destroy.
        Route::get('/projects/{project:slug}/submissions', [SubmissionController::class, 'index']);
        Route::post('/projects/{project:slug}/submissions', [SubmissionController::class, 'store']);
        Route::get('/projects/{project:slug}/submissions/{submission}', [SubmissionController::class, 'show']);
        Route::match(['put', 'patch'], '/projects/{project:slug}/submissions/{submission}', [SubmissionController::class, 'update']);
    });
});
