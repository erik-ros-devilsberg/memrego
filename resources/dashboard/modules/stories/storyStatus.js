// The story statuses as the SPA shows them. The API is the source of truth for
// which moves are allowed (app/Models/UserStoryStatus.php) and refuses the rest.

// Human labels for the status values.
export const STATUS_LABELS = {
    backlog: 'backlog',
    shaping: 'shaping',
    ready: 'ready for implementation',
    in_sprint: 'in sprint',
    done: 'done',
    archived: 'archived',
};

// The Stories page's status filter, in menu order. `active` (not done or
// archived) is the default; `all` means no status filter.
export const STORY_STATUS_FILTERS = [
    { value: 'active', label: 'Active' },
    { value: 'backlog', label: 'Backlog' },
    { value: 'shaping', label: 'Shaping' },
    { value: 'ready', label: 'Ready for implementation' },
    { value: 'in_sprint', label: 'In sprint' },
    { value: 'done', label: 'Done' },
    { value: 'archived', label: 'Archived' },
    { value: 'all', label: 'All statuses' },
];

export const DEFAULT_STORY_STATUS = 'active';

// The statuses `active` covers, as the API reads it: what the list shows by default.
export const ACTIVE_STORY_STATUSES = ['backlog', 'shaping', 'ready', 'in_sprint'];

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
