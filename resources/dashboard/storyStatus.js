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

// Allowed forward transitions, keyed by current status. `done` -> active states
// requires an explicit reopen and is intentionally absent here.
const TRANSITIONS = {
    backlog: ['shaping', 'in_sprint', 'archived'],
    shaping: ['backlog', 'in_sprint', 'archived'],
    in_sprint: ['shaping', 'done', 'backlog', 'archived'],
    done: ['archived'],
    archived: ['backlog'],
};

// Status values selectable inline from `from`: the current status (a no-op) plus
// its legal targets, ordered to match STATUSES.
export function transitionOptions(from) {
    const allowed = new Set([from, ...(TRANSITIONS[from] ?? [])]);
    return STATUSES.filter((s) => allowed.has(s));
}
