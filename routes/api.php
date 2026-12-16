<?php

use App\Http\Controllers\Api\Agent\ChatController as AgentChatController;
use App\Http\Controllers\Api\Agent\DefinitionOfDoneController as AgentDefinitionOfDoneController;
use App\Http\Controllers\Api\Agent\MilestoneController as AgentMilestoneController;
use App\Http\Controllers\Api\Agent\ModuleTagController as AgentModuleTagController;
use App\Http\Controllers\Api\Agent\RepositoryController as AgentRepositoryController;
use App\Http\Controllers\Api\Agent\RoadmapController as AgentRoadmapController;
use App\Http\Controllers\Api\Agent\SprintCommentController as AgentSprintCommentController;
use App\Http\Controllers\Api\Agent\SprintController as AgentSprintController;
use App\Http\Controllers\Api\Agent\StoryCommentController as AgentStoryCommentController;
use App\Http\Controllers\Api\Agent\SubmissionController as AgentSubmissionController;
use App\Http\Controllers\Api\Agent\UserStoryController as AgentUserStoryController;
use App\Http\Controllers\Api\Agent\WorkPackageCommentController as AgentWorkPackageCommentController;
use App\Http\Controllers\Api\Agent\WorkPackageController as AgentWorkPackageController;
use App\Http\Controllers\Api\AuditEventController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ColourModeController;
use App\Http\Controllers\Api\InstallationController;
use App\Http\Controllers\Api\MilestoneCommentController;
use App\Http\Controllers\Api\MilestoneController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectMemberController;
use App\Http\Controllers\Api\ProjectTokenController;
use App\Http\Controllers\Api\RepositoryController;
use App\Http\Controllers\Api\RoadmapCommentController;
use App\Http\Controllers\Api\RoadmapController;
use App\Http\Controllers\Api\SprintCommentController;
use App\Http\Controllers\Api\SprintController;
use App\Http\Controllers\Api\StoryCommentController;
use App\Http\Controllers\Api\SubmissionCommentController;
use App\Http\Controllers\Api\SubmissionController;
use App\Http\Controllers\Api\SubmissionVoteController;
use App\Http\Controllers\Api\ThemeController;
use App\Http\Controllers\Api\TokenController;
use App\Http\Controllers\Api\UpcomingMilestoneController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserStoryController;
use App\Http\Controllers\Api\WhoamiController;
use App\Http\Controllers\Api\WorkPackageCommentController;
use App\Http\Controllers\Api\WorkPackageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Human dashboard API — session (cookie) auth only.
|--------------------------------------------------------------------------
| Personal access tokens are confined to the /api/agent/v1 surface below, so
| `authvia:session` rejects any token-bearing request here (story 22 part 2:
| strict separation — even a wildcard admin token cannot reach these routes).
*/
// The installation's logo, public: the sign-in page shows it before anyone
// signs in. Its URL is versioned by the file (`?v=`).
Route::get('/installation/logo', [InstallationController::class, 'showLogo'])->middleware('throttle:api')->name('api.installation.logo.show');

// `project.visible`: a project the user may not see is a 404 on every route
// under it (the one such check; controllers do not repeat it). Then
// `project.writable`: an archived project is read only (every write under it is
// a 403, reactivation aside), on this surface and the agent's.
Route::middleware(['auth:sanctum', 'authvia:session', 'throttle:api', 'project.visible', 'project.writable'])->group(function () {
    Route::get('/whoami', WhoamiController::class)->name('api.whoami');
    // The signed-in person's colour mode (light or dark), on their account.
    Route::put('/colour-mode', [ColourModeController::class, 'update'])->name('api.colour-mode.update');
    // The signed-in person's theme (original or 2027), on their account.
    Route::put('/theme', [ThemeController::class, 'update'])->name('api.theme.update');
    // The installation's brand: anyone signed in reads it, an admin sets it. Human-only.
    Route::get('/installation', [InstallationController::class, 'show'])->name('api.installation.show');
    Route::patch('/installation', [InstallationController::class, 'update'])->name('api.installation.update');
    Route::post('/installation/logo', [InstallationController::class, 'storeLogo'])->middleware('throttle:uploads')->name('api.installation.logo.store');
    Route::delete('/installation/logo', [InstallationController::class, 'destroyLogo'])->name('api.installation.logo.destroy');
    // The DBADB licence: anyone signed in gets the installation code to buy one with and enters the licence; an admin removes it.
    Route::post('/installation/code', [InstallationController::class, 'storeCode'])->name('api.installation.code.store');
    Route::put('/installation/license', [InstallationController::class, 'updateLicense'])->name('api.installation.license.update');
    Route::delete('/installation/license', [InstallationController::class, 'destroyLicense'])->name('api.installation.license.destroy');
    // Accounts: the admin's list; deleting one (an admin any, a user their own). Human-only.
    Route::get('/users', [UserController::class, 'index'])->name('api.users.index');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('api.users.destroy');
    // The audit trail: admins read it; nothing changes it. Human-only.
    Route::get('/audit-events', [AuditEventController::class, 'index'])->name('api.audit-events.index');

    // The Overview's upcoming milestones, across the viewer's projects. Human-only.
    Route::get('/milestones', [UpcomingMilestoneController::class, 'index'])->name('api.milestones.upcoming');
    Route::get('/projects', [ProjectController::class, 'index'])->name('api.projects.index');
    Route::post('/projects', [ProjectController::class, 'store'])->name('api.projects.store');
    Route::get('/projects/{project:slug}', [ProjectController::class, 'show'])->name('api.projects.show');
    Route::patch('/projects/{project:slug}', [ProjectController::class, 'update'])->name('api.projects.update');
    Route::delete('/projects/{project:slug}', [ProjectController::class, 'destroy'])->name('api.projects.destroy');
    Route::put('/projects/{project:slug}/definition-of-done', [ProjectController::class, 'definitionOfDone'])->name('api.projects.definition-of-done');
    Route::put('/projects/{project:slug}/module-tags', [ProjectController::class, 'moduleTags'])->name('api.projects.module-tags');
    // A project's repositories, read on the project row; {repository} is scoped to them.
    Route::scopeBindings()->group(function () {
        Route::post('/projects/{project:slug}/repositories', [RepositoryController::class, 'store'])->name('api.projects.repositories.store');
        Route::patch('/projects/{project:slug}/repositories/{repository}', [RepositoryController::class, 'update'])->name('api.projects.repositories.update');
        Route::delete('/projects/{project:slug}/repositories/{repository}', [RepositoryController::class, 'destroy'])->name('api.projects.repositories.destroy');
    });
    // The project dashboard's numbers, counted server-side.

    // Stories nested under a project; the project binds by its slug route key,
    // the story binds by slug scoped to that project's stories() relation.
    Route::apiResource('projects.stories', UserStoryController::class)
        ->scoped(['story' => 'slug']);

    // Story gates and comments, human-only: being on this session surface is the
    // enforcement — an agent token cannot reach here. Each binds the story by
    // slug scoped to the project.
    Route::scopeBindings()->group(function () {
        // Accepting a story (done) is the product owner's human-only gate.
        Route::patch('/projects/{project:slug}/stories/{story:slug}/accept', [UserStoryController::class, 'accept'])->name('api.projects.stories.accept');
        // Plan a story into an open sprint, or back to the backlog (sprint: null).
        Route::put('/projects/{project:slug}/stories/{story:slug}/sprint', [UserStoryController::class, 'plan'])->name('api.projects.stories.sprint');

        // Comments on a story. Human-only. {comment}
        // binds by id scoped to the story's comments() relation, so a comment
        // from another story is a 404.
        Route::get('/projects/{project:slug}/stories/{story:slug}/comments', [StoryCommentController::class, 'index'])->name('api.projects.stories.comments.index');
        Route::post('/projects/{project:slug}/stories/{story:slug}/comments', [StoryCommentController::class, 'store'])->name('api.projects.stories.comments.store');
        Route::patch('/projects/{project:slug}/stories/{story:slug}/comments/{comment}', [StoryCommentController::class, 'update'])->name('api.projects.stories.comments.update');
        Route::delete('/projects/{project:slug}/stories/{story:slug}/comments/{comment}', [StoryCommentController::class, 'destroy'])->name('api.projects.stories.comments.destroy');
    });

    // Sprints nested under a project. Only the actions the story asks for
    // (no destroy) plus the dedicated approve, unapprove, cancel and close transitions.
    Route::scopeBindings()->group(function () {
        Route::get('/projects/{project:slug}/sprints', [SprintController::class, 'index']);
        Route::post('/projects/{project:slug}/sprints', [SprintController::class, 'store']);
        Route::get('/projects/{project:slug}/sprints/{sprint:slug}', [SprintController::class, 'show']);
        Route::match(['put', 'patch'], '/projects/{project:slug}/sprints/{sprint:slug}', [SprintController::class, 'update']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/approve', [SprintController::class, 'approve']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/unapprove', [SprintController::class, 'unapprove']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/cancel', [SprintController::class, 'cancel']);
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/close', [SprintController::class, 'close']);

        // Comments on a sprint as a whole; {comment} is scoped to its comments().
        Route::get('/projects/{project:slug}/sprints/{sprint:slug}/comments', [SprintCommentController::class, 'index'])->name('api.projects.sprints.comments.index');
        Route::post('/projects/{project:slug}/sprints/{sprint:slug}/comments', [SprintCommentController::class, 'store'])->name('api.projects.sprints.comments.store');
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/comments/{comment}', [SprintCommentController::class, 'update'])->name('api.projects.sprints.comments.update');
        Route::delete('/projects/{project:slug}/sprints/{sprint:slug}/comments/{comment}', [SprintCommentController::class, 'destroy'])->name('api.projects.sprints.comments.destroy');

        // Work packages within a sprint; {workPackage} binds by id scoped to the sprint's
        // workPackages(), so a work package from another sprint or project is a 404.
        // `assignee` sets, changes or clears who holds the work package.
        Route::get('/projects/{project:slug}/sprints/{sprint:slug}/work-packages', [WorkPackageController::class, 'index'])->name('api.projects.sprints.work-packages.index');
        Route::post('/projects/{project:slug}/sprints/{sprint:slug}/work-packages', [WorkPackageController::class, 'store'])->name('api.projects.sprints.work-packages.store');
        Route::get('/projects/{project:slug}/sprints/{sprint:slug}/work-packages/{workPackage}', [WorkPackageController::class, 'show'])->name('api.projects.sprints.work-packages.show');
        Route::patch('/projects/{project:slug}/sprints/{sprint:slug}/work-packages/{workPackage}', [WorkPackageController::class, 'update'])->name('api.projects.sprints.work-packages.update');
        Route::put('/projects/{project:slug}/sprints/{sprint:slug}/work-packages/{workPackage}/assignee', [WorkPackageController::class, 'assign'])->name('api.projects.sprints.work-packages.assign');
        Route::delete('/projects/{project:slug}/sprints/{sprint:slug}/work-packages/{workPackage}', [WorkPackageController::class, 'destroy'])->name('api.projects.sprints.work-packages.destroy');
        // Comments on a work package; {comment} is scoped to its comments().
        Route::get('/projects/{project:slug}/sprints/{sprint:slug}/work-packages/{workPackage}/comments', [WorkPackageCommentController::class, 'index'])->name('api.projects.sprints.work-packages.comments.index');
        Route::post('/projects/{project:slug}/sprints/{sprint:slug}/work-packages/{workPackage}/comments', [WorkPackageCommentController::class, 'store'])->name('api.projects.sprints.work-packages.comments.store');
        Route::delete('/projects/{project:slug}/sprints/{sprint:slug}/work-packages/{workPackage}/comments/{comment}', [WorkPackageCommentController::class, 'destroy'])->name('api.projects.sprints.work-packages.comments.destroy');

        // Intake submissions nested under a project; {submission} binds by id
        // scoped to the project's submissions() relation. Capture only — no
        // triage (promote/decline) and no destroy.
        Route::get('/projects/{project:slug}/submissions', [SubmissionController::class, 'index']);
        Route::post('/projects/{project:slug}/submissions', [SubmissionController::class, 'store']);
        Route::get('/projects/{project:slug}/submissions/{submission}', [SubmissionController::class, 'show']);
        Route::match(['put', 'patch'], '/projects/{project:slug}/submissions/{submission}', [SubmissionController::class, 'update']);
        // Triage: the status follows the covering story.
        Route::put('/projects/{project:slug}/submissions/{submission}/story', [SubmissionController::class, 'attachStory']);
        Route::delete('/projects/{project:slug}/submissions/{submission}/story', [SubmissionController::class, 'detachStory']);
        // Move a request to another project (human-only: no agent twin).
        Route::put('/projects/{project:slug}/submissions/{submission}/project', [SubmissionController::class, 'move'])->name('api.projects.submissions.move');
        Route::post('/projects/{project:slug}/submissions/delete', [SubmissionController::class, 'destroyMany'])->name('api.projects.submissions.destroy-many');
        Route::post('/projects/{project:slug}/submissions/{submission}/decline', [SubmissionController::class, 'decline']);
        Route::post('/projects/{project:slug}/submissions/{submission}/reopen', [SubmissionController::class, 'reopen']);
        Route::post('/projects/{project:slug}/submissions/{submission}/done', [SubmissionController::class, 'done']);
        // Up/down votes on an open request, human-only like every route here.
        Route::put('/projects/{project:slug}/submissions/{submission}/vote', [SubmissionVoteController::class, 'vote'])->name('api.projects.submissions.vote');
        Route::delete('/projects/{project:slug}/submissions/{submission}/vote', [SubmissionVoteController::class, 'withdraw'])->name('api.projects.submissions.vote.withdraw');
        // Comments on a request: any member reads and adds; edit and delete by policy.
        Route::get('/projects/{project:slug}/submissions/{submission}/comments', [SubmissionCommentController::class, 'index'])->name('api.projects.submissions.comments.index');
        Route::post('/projects/{project:slug}/submissions/{submission}/comments', [SubmissionCommentController::class, 'store'])->name('api.projects.submissions.comments.store');
        Route::patch('/projects/{project:slug}/submissions/{submission}/comments/{comment}', [SubmissionCommentController::class, 'update'])->name('api.projects.submissions.comments.update');
        Route::delete('/projects/{project:slug}/submissions/{submission}/comments/{comment}', [SubmissionCommentController::class, 'destroy'])->name('api.projects.submissions.comments.destroy');
        // Images on a request; {image} binds within the submission's images().
        Route::get('/projects/{project:slug}/submissions/{submission}/images/{image}', [SubmissionController::class, 'showImage'])->name('api.projects.submissions.images.show');
        Route::post('/projects/{project:slug}/submissions/{submission}/images', [SubmissionController::class, 'storeImage'])->middleware('throttle:uploads')->name('api.projects.submissions.images.store');
        Route::delete('/projects/{project:slug}/submissions/{submission}/images/{image}', [SubmissionController::class, 'destroyImage'])->name('api.projects.submissions.images.destroy');

        // Roadmaps and their milestones (agent twins below). {roadmap} binds by id within
        // the project's roadmaps(); {milestone} within the project's milestones()
        // (through its roadmaps), so one from another project is a 404.
        Route::get('/projects/{project:slug}/roadmaps', [RoadmapController::class, 'index'])->name('api.projects.roadmaps.index');
        Route::post('/projects/{project:slug}/roadmaps', [RoadmapController::class, 'store'])->name('api.projects.roadmaps.store');
        Route::get('/projects/{project:slug}/roadmaps/{roadmap}', [RoadmapController::class, 'show'])->name('api.projects.roadmaps.show');
        Route::patch('/projects/{project:slug}/roadmaps/{roadmap}', [RoadmapController::class, 'update'])->name('api.projects.roadmaps.update');
        Route::delete('/projects/{project:slug}/roadmaps/{roadmap}', [RoadmapController::class, 'destroy'])->name('api.projects.roadmaps.destroy');
        // The project's chosen roadmap: marking one unmarks the one before.
        Route::put('/projects/{project:slug}/roadmaps/{roadmap}/chosen', [RoadmapController::class, 'choose'])->name('api.projects.roadmaps.choose');
        Route::delete('/projects/{project:slug}/roadmaps/{roadmap}/chosen', [RoadmapController::class, 'unchoose'])->name('api.projects.roadmaps.unchoose');
        Route::post('/projects/{project:slug}/roadmaps/{roadmap}/milestones', [MilestoneController::class, 'store'])->name('api.projects.roadmaps.milestones.store');
        Route::put('/projects/{project:slug}/roadmaps/{roadmap}/milestones/order', [MilestoneController::class, 'order'])->name('api.projects.roadmaps.milestones.order');
        Route::patch('/projects/{project:slug}/milestones/{milestone}', [MilestoneController::class, 'update'])->name('api.projects.milestones.update');
        Route::delete('/projects/{project:slug}/milestones/{milestone}', [MilestoneController::class, 'destroy'])->name('api.projects.milestones.destroy');
        // Comments on a roadmap or a milestone: any member reads and adds; edit and
        // delete by policy. {comment} is scoped to its owner's comments().
        Route::get('/projects/{project:slug}/roadmaps/{roadmap}/comments', [RoadmapCommentController::class, 'index'])->name('api.projects.roadmaps.comments.index');
        Route::post('/projects/{project:slug}/roadmaps/{roadmap}/comments', [RoadmapCommentController::class, 'store'])->name('api.projects.roadmaps.comments.store');
        Route::patch('/projects/{project:slug}/roadmaps/{roadmap}/comments/{comment}', [RoadmapCommentController::class, 'update'])->name('api.projects.roadmaps.comments.update');
        Route::delete('/projects/{project:slug}/roadmaps/{roadmap}/comments/{comment}', [RoadmapCommentController::class, 'destroy'])->name('api.projects.roadmaps.comments.destroy');
        Route::get('/projects/{project:slug}/milestones/{milestone}/comments', [MilestoneCommentController::class, 'index'])->name('api.projects.milestones.comments.index');
        Route::post('/projects/{project:slug}/milestones/{milestone}/comments', [MilestoneCommentController::class, 'store'])->name('api.projects.milestones.comments.store');
        Route::patch('/projects/{project:slug}/milestones/{milestone}/comments/{comment}', [MilestoneCommentController::class, 'update'])->name('api.projects.milestones.comments.update');
        Route::delete('/projects/{project:slug}/milestones/{milestone}/comments/{comment}', [MilestoneCommentController::class, 'destroy'])->name('api.projects.milestones.comments.destroy');

        // Membership management (project authorisation tab). {user} binds within
        // the project's members() relation, so a non-member target is 404 (don't
        // leak). `store` invites by email — attaching an existing user or creating
        // a passwordless account for someone new.
        Route::get('/projects/{project:slug}/members', [ProjectMemberController::class, 'index'])->name('api.projects.members.index');
        Route::post('/projects/{project:slug}/members', [ProjectMemberController::class, 'store'])->middleware('throttle:mail')->name('api.projects.members.store');
        Route::match(['put', 'patch'], '/projects/{project:slug}/members/{user}', [ProjectMemberController::class, 'update'])->name('api.projects.members.update');
        Route::delete('/projects/{project:slug}/members/{user}', [ProjectMemberController::class, 'destroy'])->name('api.projects.members.destroy');
    });

    // The project's one chat: every member reads it, posts to it, and has their
    // own unread count (the header's pill).
    Route::get('/projects/{project:slug}/chat', [ChatController::class, 'index'])->name('api.projects.chat.index');
    Route::get('/projects/{project:slug}/chat/unread', [ChatController::class, 'unread'])->name('api.projects.chat.unread');
    Route::post('/projects/{project:slug}/chat', [ChatController::class, 'store'])->name('api.projects.chat.store');
    // Clearing it up to a message is for product owners and admins.
    Route::delete('/projects/{project:slug}/chat', [ChatController::class, 'destroy'])->name('api.projects.chat.destroy');

    // The signed-in person's own agent tokens, whatever projects they are on;
    // an admin may revoke anyone's.
    Route::get('/tokens', [TokenController::class, 'index'])->name('api.tokens.index');
    Route::post('/tokens', [TokenController::class, 'store'])->name('api.tokens.store');
    Route::patch('/tokens/{token}', [TokenController::class, 'update'])->name('api.tokens.update');
    Route::delete('/tokens/{token}', [TokenController::class, 'destroy'])->name('api.tokens.destroy');

    // Agent tokens scoped to a project (agent-tokens tab). Not under scopeBindings:
    // {token} is a personal access token bound by id, not a project relation —
    // the controller verifies the token's project scope and 404s otherwise.
    Route::get('/projects/{project:slug}/tokens', [ProjectTokenController::class, 'index'])->name('api.projects.tokens.index');
    Route::put('/projects/{project:slug}/tokens/{token}', [ProjectTokenController::class, 'link'])->name('api.projects.tokens.link');
    Route::patch('/projects/{project:slug}/tokens/{token}', [ProjectTokenController::class, 'update'])->name('api.projects.tokens.update');
    Route::delete('/projects/{project:slug}/tokens/{token}', [ProjectTokenController::class, 'destroy'])->name('api.projects.tokens.destroy');
});

/*
|--------------------------------------------------------------------------
| Agent API — personal-access-token auth only, scoped by project.
|--------------------------------------------------------------------------
| `authvia:token` rejects session/cookie requests (the human SPA cannot
| authenticate here). `project.scope` then admits the request only when the
| {project} in the URL is within the token's project scope (`project:<slug>`).
| What the agent may DO on that project is decided by the token owner's live
| role in the controllers' policies — not by the token.
*/
Route::prefix('agent/v1')->middleware(['auth:sanctum', 'authvia:token', 'throttle:agent'])->group(function () {
    // Agent equivalent of the human whoami probe: identity + token scope.
    Route::get('/whoami', WhoamiController::class)->name('api.agent.whoami');

    Route::prefix('projects/{project:slug}')->middleware(['project.scope', 'project.visible', 'project.writable'])->scopeBindings()->group(function () {
        // Full CRUD on user stories — authorized by the owner's role per request.
        Route::get('stories', [AgentUserStoryController::class, 'index']);
        Route::post('stories', [AgentUserStoryController::class, 'store']);
        Route::get('stories/{story:slug}', [AgentUserStoryController::class, 'show']);
        Route::match(['put', 'patch'], 'stories/{story:slug}', [AgentUserStoryController::class, 'update']);
        Route::delete('stories/{story:slug}', [AgentUserStoryController::class, 'destroy']);
        // Story comments: the product owner, the developers and their agents talk
        // there, so agents read and add them. Edit and delete are for the dashboard.
        Route::get('stories/{story:slug}/comments', [AgentStoryCommentController::class, 'index']);
        Route::post('stories/{story:slug}/comments', [AgentStoryCommentController::class, 'store']);

        // Full CRUD on submissions plus the triage endpoints, matching the human
        // surface; `destroy` (hard delete) is the one extra power, still bounded
        // by the owner's role.
        Route::get('submissions', [AgentSubmissionController::class, 'index']);
        Route::post('submissions', [AgentSubmissionController::class, 'store']);
        Route::get('submissions/{submission}', [AgentSubmissionController::class, 'show']);
        Route::match(['put', 'patch'], 'submissions/{submission}', [AgentSubmissionController::class, 'update']);
        Route::put('submissions/{submission}/story', [AgentSubmissionController::class, 'attachStory']);
        Route::delete('submissions/{submission}/story', [AgentSubmissionController::class, 'detachStory']);
        Route::post('submissions/{submission}/decline', [AgentSubmissionController::class, 'decline']);
        Route::post('submissions/{submission}/reopen', [AgentSubmissionController::class, 'reopen']);
        Route::post('submissions/{submission}/done', [AgentSubmissionController::class, 'done']);
        // Comments are read only for agents: the product owner talks to them there.
        Route::get('submissions/{submission}/comments', [AgentSubmissionController::class, 'comments']);
        Route::delete('submissions/{submission}', [AgentSubmissionController::class, 'destroy']);
        Route::get('submissions/{submission}/images/{image}', [AgentSubmissionController::class, 'showImage'])->name('api.agent.projects.submissions.images.show');
        Route::post('submissions/{submission}/images', [AgentSubmissionController::class, 'storeImage'])->middleware('throttle:uploads')->name('api.agent.projects.submissions.images.store');
        Route::delete('submissions/{submission}/images/{image}', [AgentSubmissionController::class, 'destroyImage'])->name('api.agent.projects.submissions.images.destroy');

        // Full CRUD on sprints. No approve route — approval is human-only, and
        // the write requests refuse to start a sprint.
        Route::get('sprints', [AgentSprintController::class, 'index']);
        Route::post('sprints', [AgentSprintController::class, 'store']);
        Route::get('sprints/{sprint:slug}', [AgentSprintController::class, 'show']);
        Route::match(['put', 'patch'], 'sprints/{sprint:slug}', [AgentSprintController::class, 'update']);
        Route::delete('sprints/{sprint:slug}', [AgentSprintController::class, 'destroy']);
        Route::get('sprints/{sprint:slug}/comments', [AgentSprintCommentController::class, 'index']);
        Route::post('sprints/{sprint:slug}/comments', [AgentSprintCommentController::class, 'store']);

        // Work packages: the project-wide list (`?assignee=me`, `?status=open,in_progress`)
        // is how an agent finds its human's work; the sprint-scoped routes claim,
        // start, hand over and finish. Same rules as the human surface.
        Route::get('work-packages', [AgentWorkPackageController::class, 'projectIndex']);
        Route::get('sprints/{sprint:slug}/work-packages', [AgentWorkPackageController::class, 'index']);
        Route::post('sprints/{sprint:slug}/work-packages', [AgentWorkPackageController::class, 'store']);
        Route::get('sprints/{sprint:slug}/work-packages/{workPackage}', [AgentWorkPackageController::class, 'show']);
        Route::patch('sprints/{sprint:slug}/work-packages/{workPackage}', [AgentWorkPackageController::class, 'update']);
        Route::put('sprints/{sprint:slug}/work-packages/{workPackage}/assignee', [AgentWorkPackageController::class, 'assign']);
        Route::delete('sprints/{sprint:slug}/work-packages/{workPackage}', [AgentWorkPackageController::class, 'destroy']);
        Route::get('sprints/{sprint:slug}/work-packages/{workPackage}/comments', [AgentWorkPackageCommentController::class, 'index']);
        Route::post('sprints/{sprint:slug}/work-packages/{workPackage}/comments', [AgentWorkPackageCommentController::class, 'store']);

        // The project's one chat: each turn the agent reads what anyone but itself
        // posted since its last read and posts its progress. Questions go to story
        // and work package comments instead.
        Route::get('chat', [AgentChatController::class, 'index']);
        Route::post('chat', [AgentChatController::class, 'store']);

        // The project's module tags: any member reads them, a product owner sets them.
        // Any member reads the repositories; writing them is for the dashboard.
        Route::get('repositories', [AgentRepositoryController::class, 'index']);
        Route::get('module-tags', [AgentModuleTagController::class, 'index']);
        Route::put('module-tags', [AgentModuleTagController::class, 'update']);

        // Roadmaps and their milestones: the same policies and writes as the human
        // surface (every member reads; product owners and developers write), lean
        // rows. Choosing a roadmap stays in the dashboard.
        Route::get('roadmaps', [AgentRoadmapController::class, 'index']);
        Route::post('roadmaps', [AgentRoadmapController::class, 'store']);
        Route::get('roadmaps/{roadmap}', [AgentRoadmapController::class, 'show']);
        Route::patch('roadmaps/{roadmap}', [AgentRoadmapController::class, 'update']);
        Route::delete('roadmaps/{roadmap}', [AgentRoadmapController::class, 'destroy']);
        Route::post('roadmaps/{roadmap}/milestones', [AgentMilestoneController::class, 'store']);
        Route::put('roadmaps/{roadmap}/milestones/order', [AgentMilestoneController::class, 'order']);
        Route::patch('milestones/{milestone}', [AgentMilestoneController::class, 'update']);
        Route::delete('milestones/{milestone}', [AgentMilestoneController::class, 'destroy']);

        // The Definition of Done: any member reads it, the team (product owners
        // and developers) sets it.
        Route::get('definition-of-done', [AgentDefinitionOfDoneController::class, 'index']);
        Route::put('definition-of-done', [AgentDefinitionOfDoneController::class, 'update']);
    });
});
