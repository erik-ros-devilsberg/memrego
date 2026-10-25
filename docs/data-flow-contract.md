# Data-flow contract (story 58)

Status: draft, not yet approved.


Builds on what requests, stories, sprints and work packages already do; answers the audit (57) by number.

### 1. Item types
`project`, `member`, `request`, `story`, `sprint`, `work_package`. Each has a single-item endpoint gated by its view policy (exists for all but `member`: new `GET /api/projects/{p}/members/{user}`). Comments, votes and images are part of their parent: any change to one (add, edit, delete) touches the parent and tells the parent (audit 3, 6). Agent tokens are not pushed: a token is its owner's (and the product owner's) own, and the tokens tab loads them when opened (audit 4).

### 2. Write responses (human surface)
- One envelope everywhere: `{ data: <root row>, projects?, members?, requests?, stories?, sprints?, work_packages?, removed?: { <type>: [ids] } }`. Every list holds complete rows in their own resource shape. The work package endpoints' `sprint` becomes `sprints: [row]`.
- The response holds every item the write changed, the root first:
  - story update / accept / archive: the story + its requests (as now)
  - **story plan: the story + every sprint it left or joined + its requests** (audit 8)
  - sprint store / update / approve / cancel / close: the sprint + every story it moved (added, removed, status) + their requests (audit 9)
  - work package writes: the work package + its sprint (counts)
  - request writes: the request (triage: as now)
  - comment / vote writes: the comment (if any) + its parent row
  - project update / Definition of Done / module tags / archive: the project
  - member add / role change: the member + the project; member remove: the project, `removed: { members: [id] }` + the work packages it released
- **Agent surface:** stays lean (one item, slugs instead of rows). Agents keep no stores; they read what they need. Documented per endpoint in docs/agent-api.md.

### 3. Rows reference related items by id, not by copy (audit 11, 12)
- A row names a related **item** by id only; the client reads it from that item's store: request `user_story_id` (drops `user_story {slug,title,status}`), work package `user_story_id` (drops `story {slug,title}`), story's sprint read from the sprints store (drops `sprint {slug,name,status}`; the shown sprint becomes a getter over sprint rows' `stories`).
- A related **user** stays an `{id, name}` copy (`assignee`, `filed_by`, `created_by_name`, `shaped_by_name`, `closed_by_name`): no endpoint renames a user, so these cannot go stale. Revisit if one ever does.
- The stakeholder exception: a stakeholder sees no sprints, so a story's sprint shows for those who hold sprints only (as now).

### 4. Notifications
- One per write per recipient, after commit (as now): `{ project, messages, changes: [{ type, id, action: created|updated|deleted, updated_at, slug | sprint, story }] }`. `action` replaces `deleted`. `messages` stay the event feed's text, so `title`/`status`/`status_changed` are not repeated per change (deviation from the AC wording, same information).
- `changes` lists exactly what the write response holds (2), every write endpoint included: project writes and member writes are told now (audit 1, 2), comment edits tell their story (audit 3), a sprint's moved stories are listed (audit 9).
- Recipients: members and admins, each only the items their policies show (as now). A **project** change goes to every member; a **member** change goes to every member (the roster); being **removed** reaches the removed user as `{ type: project, action: deleted }`, and **added** as `{ type: project, action: created }`.
- **Project numbers:** the project row carries the Overview numbers (70: active requests, stories, active sprints, running sprint's work packages done / in progress / open). Every notification for a project therefore also lists the project (`updated`): `ProjectChanged::send` touches the project explicitly and says so in its docblock.

### 5. The client
- Every store is an options store with one `apply` that takes the envelope apart into each type's store, and `remove` for `removed` and deleted changes (60). New: projects (loaded at login, all of the user's projects) and members (loaded with the project); tokens become an options store with no push.
- The open project: every change is taken by its store (fetch unless that version is held; deleted removes). Other projects: only `project` changes are taken (the Overview numbers, the switcher; deleted removes it from the list). The summary store and `/summary` go; the open project's numbers are getters over the stores (60, audit 14, 19).
- The Overview listens for project changes (audit 13, 20).

### 6. Order and versions
- `updated_at` is the version. `apply` keeps a row unless the incoming one is newer or the same version; `take` skips a fetch when it holds that version.
- The writer's tab never hears its own write (`toOthers`), so a write response and its own notification cannot cross. A fetched row older than one held is dropped by `apply`.

### 7. Writes past the model and hooks (59, audit 5, 6, 7)
- `moveOpenStories` saves each story through the model (and lists it, 4); the vote withdrawal deletes the vote model.
- No model hooks: deleting a request deletes its images, and an image its file, in the code that deletes (`ManagesSubmissionImages`), on every delete path (human bulk delete, agent delete).
- A test fails when a mass update or delete on Sprint, UserStory, WorkPackage, Submission or Project is added.

### 8. Agent sprint delete (audit 10)
Deleting a sprint moves its open stories to the backlog first (as cancel does), deletes its work packages explicitly, and tells all of them.

### Open for your decision
- **A.** Item references by id (3): the cleanest end to stale copies, but it changes the human payloads of requests, stories and work packages and the components that read them. The alternative is to keep the copies and tell every row that carries one when the related item changes.
- **B.** Project numbers on the project row with a touch per write (4): the alternative is Overview numbers loaded per project on demand, without push.
