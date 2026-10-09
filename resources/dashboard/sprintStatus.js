// Mirror of the server-side SprintStatus values (app/Models/SprintStatus.php).
// Unlike stories, sprints have no transition rules — any status can move to any
// other — so this module only carries labels and the dashboard's display
// grouping. The API remains the source of truth.

export const SPRINT_STATUSES = ['proposed', 'approved', 'in_progress', 'review', 'done', 'cancelled'];

// Human labels for the status values. Each names what its gate means: a
// product owner approves the plan, the developers say it is ready for review.
export const SPRINT_STATUS_LABELS = {
    proposed: 'proposed',
    approved: 'plan approved',
    in_progress: 'running',
    review: 'ready for review',
    done: 'done',
    cancelled: 'cancelled',
};

// The lifecycle as the sprint page's stepper shows it. Cancelled is off the path.
export const SPRINT_STEPS = [
    { status: 'proposed', label: 'Proposed' },
    { status: 'approved', label: 'Plan approved' },
    { status: 'in_progress', label: 'Running' },
    { status: 'review', label: 'Ready for review' },
    { status: 'done', label: 'Done' },
];

// Statuses whose timebox has started: the goal and dates are fixed (server-enforced).
export const STARTED_STATUSES = ['approved', 'in_progress', 'review'];

// How the list view buckets sprints, in display order. Empty groups are hidden.
export const SPRINT_GROUPS = [
    { key: 'proposed', title: 'Proposed', statuses: ['proposed'] },
    { key: 'active', title: 'Plan approved / Running', statuses: ['approved', 'in_progress'] },
    { key: 'review', title: 'Ready for review', statuses: ['review'] },
    { key: 'recent', title: 'Recent', statuses: ['done', 'cancelled'] },
];

export function sprintStatusLabel(status) {
    return SPRINT_STATUS_LABELS[status] ?? status;
}

// The step a status sits on, or -1 for a cancelled sprint.
export function sprintStep(status) {
    return SPRINT_STEPS.findIndex((s) => s.status === status);
}
