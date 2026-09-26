// Mirror of the server-side UserStoryStatus rules (app/Models/UserStoryStatus.php).
// Kept in sync by hand so the SPA only offers transitions the API will accept;
// the API remains the source of truth and rejects anything illegal.

export const STATUSES = ['backlog', 'shaping', 'in_sprint', 'done', 'archived'];

// Human labels for the status values.
export const STATUS_LABELS = {
    backlog: 'backlog',
    shaping: 'shaping',
    in_sprint: 'in sprint',
    done: 'done',
    archived: 'archived',
};

// Statuses a plain create or update may set. `done` is the product owner's
// acceptance, reached only through the accept action (stories store `accept`).
export const ASSIGNABLE = STATUSES.filter((s) => s !== 'done');

// Allowed forward transitions, keyed by current status. `done` -> active states
// requires an explicit reopen and is intentionally absent here, and nothing
// moves to `done` here either: that is accept.
const TRANSITIONS = {
    backlog: ['shaping', 'in_sprint', 'archived'],
    shaping: ['backlog', 'in_sprint', 'archived'],
    in_sprint: ['shaping', 'backlog', 'archived'],
    done: ['archived'],
    archived: ['backlog'],
};

// Status values selectable inline from `from`: the current status (a no-op) plus
// its legal targets, ordered to match STATUSES.
export function transitionOptions(from) {
    const allowed = new Set([from, ...(TRANSITIONS[from] ?? [])]);
    return STATUSES.filter((s) => allowed.has(s));
}
