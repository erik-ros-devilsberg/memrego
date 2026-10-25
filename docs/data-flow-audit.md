# Data-flow audit (story 57)


Requests, stories, sprints and work packages are on the new data layer (63, 66, 67, 68, 69). What is left:

### Server: writes that tell nobody (no notification)
1. `ProjectController@store/update/definitionOfDone/moduleTags/destroy` (ProjectController.php:46-96): a project change pushes nothing; `ProjectChanged` has no project type (ProjectChanged.php:103-108). Other tabs keep the old name, Definition of Done, module tags, archived status.
2. `ProjectMemberController@store` (:71): adding a member pushes nothing; the new member's project list and the roster in other tabs stay stale. `update`/`destroy` (:95, :118) push only the released work packages, not the membership or the project; a removed member keeps the project in their list.
3. `StoryCommentController@update` (:69): an edited comment pushes nothing and does not touch the story; `StoryComments` reloads only when `comment_count` moves (StoryComments.vue:45), so other tabs keep the old text.
4. `ProjectTokenController` (:53, :77, :91): no push (low impact: tokens are the owner's own).

### Server: writes past the model (59)
5. `SyncsSprintStories::moveOpenStories` (SyncsSprintStories.php:69-71): mass update of story statuses when a sprint's story list changes; the stories are not saved through the model and not listed in the notification.
6. `StoryVoteController@withdraw` (:52): mass delete of the vote (the story is touched and told after, :78-80).
7. Model hooks still doing work out of sight: `Submission::booted` deleting its images (Submission.php:31), `SubmissionImage::booted` deleting the file (SubmissionImage.php:21).

### Server: writes that change more than they return or tell (56)
8. `UserStoryController@plan` (:140-155): detaches the story from other open sprints and joins the target, but returns and tells only the story and its requests: both sprints' rows (stories list, `stories_count`) stay stale, in the writer's tab too.
9. `SprintController@update` with `stories` (:77-85): stories added or removed by the sync (moveOpenStories) are not in the notification; the removed ones are returned to the writer only. Other tabs refetch the sprint, which brings its current stories, but a removed story keeps its old status and sprint there.
10. `Agent\SprintController@destroy` (:92-93): deleting a sprint leaves its stories in `in_sprint`/`shaping` with no sprint and deletes its work packages by FK cascade; only the sprint is told.
11. A rename does not reach every copy other rows carry: a story rename leaves `work_package.story.title` stale (a story notification brings the story and its requests, not its work packages); a member's name change would leave every `assignee`/`filed_by`/`*_name` copy stale (see 12). Sprint and story notifications do refresh the stories and requests they bring.

### Partial embeds (58)
12. Rows carry slimmed-down copies of related items: request `user_story {slug,title,status}` and `filed_by {id,name}`, story `sprint {slug,name,status}` and `created_by_name`, work package `story {slug,title}` and `assignee {id,name}`, sprint `shaped_by_name`/`closed_by_name`. Each is a copy that goes stale when the related item changes (11). Either the client reads them from the related item's store (by id), or every write tells the rows that carry them.

### Client: stores not on the new pattern (60)
13. `projects.js`: setup store, `upsert` re-sorts a copied list (:52-55); no `take`, nothing applies a pushed project change; `Overview` loads once (Overview.vue:17) and never hears a change.
14. `summary.js`: a second, server-counted copy of the dashboard numbers, refetched on every notification for the project (ProjectDetail.vue:133). The numbers are not getters over the stores.
15. `members.js`, `tokens.js`: setup stores with hand-kept lists (`invite` sorts into a copy :61, `remove` filters :69); no push reaches them, so the roster and the work package dialog's assignee list (WorkPackageDialog.vue:53) go stale.
16. `auth.js`, `liveEvents.js`: setup stores (not item stores; listed for the AC "every store is an options store").

### Client: components (61)
17. Copies of store rows shown read-only: `DefinitionOfDone.vue:14` and `ModuleTags.vue:15` show their copy, not the project row, for viewers who cannot edit, so a change never shows.
18. `ref()` for local state instead of one `reactive` state: ProjectDetail, ProjectForm, ProjectSwitcher, ProjectSettings, DefinitionOfDone, ProjectMembers, ProjectTokens, EventFeed, AppHeader, AccountMenu, the auth views (SignIn, ForgotPassword, ResetPassword, TwoFactorChallenge, TwoFactorSetup). (Template refs to elements are fine.)
19. `ProjectDetail.vue:133`: a reload rule left (`summaryStore.load` on every notification).

### Client: notifications (62)
20. Notifications for other projects are dropped by `useLive` per project; nothing handles a change to a project itself (needs 1), so the project list, switcher and Overview never follow.
