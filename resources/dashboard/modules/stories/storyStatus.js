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

// The Stories page's status filter, in menu order. `active` (not done or
// archived) is the default; `all` means no status filter.
export const STORY_STATUS_FILTERS = [
    { value: 'active', label: 'Active' },
    { value: 'backlog', label: 'Backlog' },
    { value: 'shaping', label: 'Shaping' },
    { value: 'in_sprint', label: 'In sprint' },
    { value: 'done', label: 'Done' },
    { value: 'archived', label: 'Archived' },
    { value: 'all', label: 'All statuses' },
];

export const DEFAULT_STORY_STATUS = 'active';

// A status as a pill reads it: "In sprint".
export function storyPill(status) {
    const label = STATUS_LABELS[status] ?? status;
    return label.charAt(0).toUpperCase() + label.slice(1);
}

// A story is ready for the product owner to accept when it is still in the
// sprint and every work package that delivers it is done (none counts as done).
export function isReady(story, workPackages) {
    if (story.status !== 'in_sprint') return false;
    return workPackages.filter((w) => w.story?.slug === story.slug).every((w) => w.status === 'done');
}

// What a story's pill says inside a sprint: how far its work is. "In sprint"
// would tell nothing there. Done once accepted; Ready when every one of its
// work packages is done; otherwise the count.
export function storyProgress(story, workPackages) {
    if (story.status === 'done') return storyPill('done');
    const own = workPackages.filter((w) => w.story?.slug === story.slug);
    if (own.length === 0) return 'No work packages';
    const done = own.filter((w) => w.status === 'done').length;
    return done === own.length && story.status === 'in_sprint' ? 'Ready' : `${done} of ${own.length} done`;
}
