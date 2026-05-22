---
story: User story resource
created: 2026-05-22
---

## Description

The hub is the source of truth for user stories across all Devilsberg projects. A user story belongs to a project, has a title, description, acceptance criteria, status (`backlog`, `shaping`, `in_sprint`, `done`, `archived`), and a slug used by agents (the same `NN-name` convention the agile plugin expects in `docs/user-stories/backlog/`).

Humans write stories in the hub's UI (story 10 builds that UI). Agents fetch them via the API (story 13). When an agent in a project repo shapes a sprint, the hub records the sprint (story 11) and updates story status.

## Acceptance Criteria

- A `user_stories` table exists with at least: `id`, `project_id` (FK), `slug` (unique within project, kebab-case, often `NN-name`), `title`, `description` (markdown text), `acceptance_criteria` (markdown text or json list — pick one and document it), `status` (enum as above), `created_by` (user FK), timestamps.
- An Eloquent `UserStory` model with a `project()` relation and `scopeVisibleTo($user)` that defers to the project policy.
- A `UserStoryPolicy` that mirrors the project policy: you can see/edit stories on projects you can access.
- REST endpoints under `/api/projects/{slug}/stories`: index, show, store, update, destroy. Validate that `slug` uniqueness is per project.
- A status transition rule prevents illegal jumps (e.g. you cannot move from `done` back to `backlog` silently — require explicit reopen).
- Tests cover: CRUD, scoping by project access, status transitions (legal and illegal).
- The chosen representation of `acceptance_criteria` is recorded in `docs/system.md`.
