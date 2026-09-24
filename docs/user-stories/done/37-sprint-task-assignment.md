---
story: Sprint Task Assignment
created: 2026-09-24
---

## Description

A sprint's tasks are a `{text, done}` JSON checklist today, so work cannot be
split between people. The first reason for tasks is **parallelism**: several
developers, and their agents, working on one sprint at the same time, each on
their own tasks.

Tasks become their own resource under a sprint. A task can be assigned to a
developer or product-owner, reassigned or handed over, and marked finished. An
agent is a token acting as its human, so an agent sees and works the tasks
assigned to that human. How a developer divides their tasks between their own
agents is up to the developer.

This story is server plumbing only: the data model, the rules, the human API and
the agent API. The dashboard UI follows later. Checking whether the tasks cover
a sprint's stories can itself be a task, so there is no story-to-task link for
now.

## Acceptance Criteria

- A sprint has an ordered list of tasks. Each task has a text, a status (`open`,
  `in_progress` or `done`) and an optional assignee.
- `in_progress` tells everyone, including the assignee's other agents, that
  someone is working on the task. Only an assigned task can be in progress.
  Reassigning or releasing a task resets it to `open`.
- Existing JSON checklist items are migrated into the new tasks (order, text,
  done kept) and the JSON `tasks` column is removed. The sprint APIs no longer
  accept or return `tasks` as JSON.
- Only developers and product-owners of the project can be assignees.
- A product-owner can assign, reassign and unassign any task. A developer can
  claim an unassigned task (assign it to themselves), and can hand over or
  release a task assigned to them. Admins can do anything.
- A task's assignee or a product-owner can move it between `open`,
  `in_progress` and `done`.
- Product-owners and developers can create and edit tasks. Product-owners can
  delete them. Stakeholders can read only. Non-members get 404.
- An agent token can list the tasks assigned to its human on a project, and can
  claim, start, hand over and finish them under that human's live role (same rules as
  the human).
- A member removed from the project has their open tasks unassigned. A deleted
  user's tasks become unassigned.
