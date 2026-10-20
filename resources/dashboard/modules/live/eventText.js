// How a pushed change (live.js) reads in the header's event log, and where it
// leads: in the words the pages use for each status.
import { sprintStatusLabel } from '../sprints/sprintStatus.js';
import { STATUS_LABELS as STORY_STATUS_LABELS } from '../stories/storyStatus.js';

const NOUNS = { request: 'Request', story: 'Story', sprint: 'Sprint', work_package: 'Work package' };

const WORK_PACKAGE_STEPS = { open: 'reopened', in_progress: 'started', done: 'done' };

function statusWords(event) {
    switch (event.kind) {
        case 'sprint': return `moved to ${sprintStatusLabel(event.status)}`;
        case 'story': return `moved to ${STORY_STATUS_LABELS[event.status] ?? event.status}`;
        case 'work_package': return WORK_PACKAGE_STEPS[event.status] ?? event.status;
        default: return event.status;
    }
}

export function eventText(event) {
    const noun = NOUNS[event.kind] ?? event.kind;
    if (event.action === 'created') {
        return event.kind === 'request' ? `New request: ${event.title}` : `New ${noun.toLowerCase()} "${event.title}"`;
    }
    if (event.action === 'deleted') {
        return `${noun} "${event.title}" deleted`;
    }
    return `${noun} "${event.title}" ${event.status_changed ? statusWords(event) : 'edited'}`;
}

// The page that shows the item; a deleted one leads to its list.
export function eventLink(event) {
    const base = `/projects/${event.project}`;
    const gone = event.action === 'deleted';
    switch (event.kind) {
        case 'sprint': return gone ? `${base}/sprints` : `${base}/sprints/${event.slug}`;
        case 'work_package': return `${base}/sprints/${event.sprint}`;
        case 'story': return gone ? `${base}/stories` : `${base}/stories/${event.slug}`;
        default: return gone ? `${base}/requests` : `${base}/requests?request=${event.id}`;
    }
}
