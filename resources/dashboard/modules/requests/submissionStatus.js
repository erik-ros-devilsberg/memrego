// Shared vocabulary for requests (submissions): the status filter options and
// the one pill that says a request's status and type together ("New bug").

// The status filter, in display order. `active` (new + promoted) is the
// default; `all` asks for every status (the API gets no status filter).
export const REQUEST_STATUS_FILTERS = [
    { value: 'active', label: 'Active' },
    { value: 'new', label: 'New' },
    { value: 'promoted', label: 'Promoted' },
    { value: 'done', label: 'Done' },
    { value: 'declined', label: 'Declined' },
    { value: 'all', label: 'All statuses' },
];

export const DEFAULT_REQUEST_STATUS = 'active';

// The statuses `active` covers, as the API reads it: what the list shows by default.
export const ACTIVE_REQUEST_STATUSES = ['new', 'promoted'];

// A request's pill says one short thing: its status. A bug is still told
// apart by the pill's danger-coloured outline (`.badge--bug`).
export function requestPill(submission) {
    const status = submission.status ?? '';
    return `${status.charAt(0).toUpperCase()}${status.slice(1)}`;
}

// How people name a request: its number, the one the hub CLI and agent API use.
export function requestNumber(request) {
    return `#${request.id}`;
}
