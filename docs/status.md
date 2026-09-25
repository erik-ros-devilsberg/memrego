# Sprint Status

Maintained by the agile plugin. One row per sprint — updated by `/agile:shape`, `/agile:execute`.

| Sprint | Slug | Status | Description |
|--------|------|--------|-------------|
| Laravel Bootstrap | laravel-bootstrap | done | Stand up the Laravel app on MariaDB with a Blade placeholder route. |
| Human Auth with TOTP 2FA | human-auth-totp-2fa | done | Mandatory email/password + TOTP 2FA login with recovery codes and a CLI-only admin creator. |
| Projects with Roles and Policy | projects-with-roles-and-policy | done | Project resource, role pivot, and the policy pattern reused across the hub. |
| Agent API Auth with Sanctum | agent-api-auth-with-sanctum | done | Sanctum tokens for agents with project-scoped abilities and a /api/whoami probe. |
| Vue Dashboard Shell | vue-dashboard-shell | done | Vue 3 SPA mounted at /dashboard with BEM CSS imported from the marketing site. |
| Projects Overview Dashboard | projects-overview-dashboard | done | Vue Overview page renders a card per visible project from /api/projects. |
| Project Detail Page | project-detail-page | done | Per-project workspace with config-ordered section slots for goals, stories, sprints. |
| User Story Resource | user-story-resource | done | Project-scoped user_stories model, policy, REST API, and status transition guard. |
| User Story Management UI | user-story-management-ui | done | Dashboard UI to author, edit, and triage user stories — the first human write surface. |
| Sprint Resource | sprint-resource | done | Sprint model, policy, REST API, approval gate, and cascading story-status changes. |
| Sprint Shaping and Approval UI | sprint-shaping-and-approval-ui | done | Dashboard UI to review, edit, approve, and cancel sprints per project. |
| Brand Dark Foundation | brand-dark-foundation | done | Flip the app to the brand's dark-first theme with correct fonts, tokens, and logo. |
| Brand Dark Components and Auth | brand-dark-components-and-auth | done | Re-theme the 9 dashboard components dark and give the auth flow a brand-aligned layout. |
| Role Vocabulary Rename | role-vocabulary-rename | done | Rename pivot roles to agile vocabulary and add a developer execution role. |
| Submission Intake | submission-intake | done | Submissions resource plus stakeholder request form and own-submissions list; capture only, no triage. |
| Dashboard Layout and Kind Removal | dashboard-layout-and-kind-removal | done | Left sidebar nav, bigger logo, raised cards, and full removal of the project kind enum. |
| Remove Mandatory 2FA Gate | remove-mandatory-2fa-gate | done | Stop forcing 2FA enrollment so users reach the dashboard; keeps 2FA code for story 19. |
| Agent Token Model — Retire Agent Accounts | agent-token-model | done | Retire agent user accounts; an agent becomes a scoped token issued to a human. |
| Agent API Surface and Auth Separation | agent-api-surface-and-auth-separation | done | Dedicated /api/agent/* surface, token-vs-session separation, and full-CRUD agent user stories. |
| Agent API Submissions and Sprints | agent-api-submissions-and-sprints | done | Full-CRUD agent submissions and sprints, human-only approval, and the agent-api.md contract. |
| Password Reset | password-reset | done | Enable Fortify self-service password reset with two Blade pages; drop obsolete agent-safety clauses. |
| Unit-Test the Domain Layer | unit-test-domain-layer | done | Fast isolated unit tests for status classes, the story transition guard, token-ability matching, policies, and model logic. |
| Agent Surface Authorizes as the Owner | agent-surface-authorizes-as-owner | done | Agent requests obey the owner's live role via the human policies; role changes propagate. |
| Collapse Agent Tokens to a Project Scope | agent-token-project-scope | done | Token becomes authn + a project scope from the issuer's projects; fine-grained abilities removed. |
| Dashboard CSS Reorganisation into Generic Primitives | dashboard-css-reorganisation | done | Rebuild the dashboard CSS as token-driven generic primitives so one change restyles everything. |
| Project Page Reorganisation | project-page-reorganisation | done | Fixed two-column project page, framing in the header, and modals freed from their column. |
| Project Goals and Priorities | project-goals-and-priorities | done | Two prose fields on projects, read/write via the project resource, with a bounded header readout and edit modal. |
| Project Modal Shell and Data Tab | project-modal-shell-and-data-tab | done | Settings modal behind a gear icon, header excerpt, project-data tab, and admin-only add-project button. |
| Project Authorisation Tab | project-authorisation-tab | done | Modal tab and membership API to manage project members and roles per the owner/admin rules. |
| Agent Tokens Tab | agent-tokens-tab | done | Modal tab and token API to create, list, and revoke per-project agent tokens with descriptions. |
| Pinia Foundation and Projects Store | pinia-foundation-and-projects-store | done | Introduce Pinia and a projects store so the sidebar and Overview share one source of truth. |
| Submissions Pinia Store | submissions-pinia-store | done | Per-project submissions store so created and edited requests reflect everywhere without reload. |
| User Stories Pinia Store | user-stories-pinia-store | done | Per-project user-stories store shared by the list and single-story edit view. |
| Sprints Pinia Store | sprints-pinia-store | done | Per-project sprints store shared by the sprint list and review/approve view. |
| Project Members Pinia Store | project-members-pinia-store | done | Per-project members store so the roster is one source of truth across surfaces. |
| Agent Tokens Pinia Store | agent-tokens-pinia-store | done | Per-project tokens store preserving the one-time-plaintext reveal without persisting it. |
| Story Votes | story-votes | done | Human members up/down vote user stories; counts in list and detail, human-only. |
| Submission Story Linkage | submission-story-linkage | done | Link a promoted submission to its covering story; submission survives the story. |
| Story Comments | story-comments | done | Human members comment on stories; authors edit their own; owners and admins moderate deletes. |
| Role Lookup From Loaded Memberships | role-lookup-from-loaded-memberships | done | One per-request role lookup for all policies; list endpoints stop querying per row. |
| Members and Tokens Without N+1 | members-and-tokens-without-n-plus-one | done | Members and tokens endpoints cost constant queries regardless of roster or token count. |
| Sprint Tasks Resource | sprint-tasks-resource | done | Tasks as their own table with status, assignment rules, and a human API. |
| Agent Task API | agent-task-api | done | Agents list, claim, start, hand over and finish their human's tasks. |
| Project Header Menu | project-header-menu | done | Lean project header with a six-item menu; each area gets its own page. |
| Project Switcher Replaces the Sidebar | project-switcher-no-sidebar | done | Drop the sidebar; header row gets logo, project switcher dropdown, and account controls. |
| Hub CLI | hub-cli | in-progress | Python stdlib CLI covering all 22 agent API routes with a route-coverage test. |
| Hub Plugin Skills | hub-plugin-skills | planned | Installable hub plugin with setup, requests, backlog and work skills. |
