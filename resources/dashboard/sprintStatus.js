// Mirror of the server-side SprintStatus values (app/Models/SprintStatus.php).
// Unlike stories, sprints have no transition rules — any status can move to any
// other — so this module only carries labels and the dashboard's display
// grouping. The API remains the source of truth.

export const SPRINT_STATUSES = ['proposed', 'approved', 'in_progress', 'review', 'done', 'cancelled'];

// Human labels for the status values.
export const SPRINT_STATUS_LABELS = {
    proposed: 'proposed',
    approved: 'approved',
    in_progress: 'in progress',
    review: 'in review',
    done: 'done',
    cancelled: 'cancelled',
};

// How the list view buckets sprints, in display order. Empty groups are hidden.
export const SPRINT_GROUPS = [
    { key: 'proposed', title: 'Proposed', statuses: ['proposed'] },
    { key: 'active', title: 'Approved / In progress', statuses: ['approved', 'in_progress'] },
    { key: 'review', title: 'Waiting for sign-off', statuses: ['review'] },
    { key: 'recent', title: 'Recent', statuses: ['done', 'cancelled'] },
];

export function sprintStatusLabel(status) {
    return SPRINT_STATUS_LABELS[status] ?? status;
}
