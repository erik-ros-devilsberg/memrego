// Where a changed item (one of a notification's changes, live.js) leads from
// the header's event log: the page that shows it, or its list once deleted.
// What the line says comes from the server (the notification's messages).
export function eventLink(project, change) {
    const base = `/projects/${project}`;
    switch (change.type) {
        case 'sprint': return change.deleted ? `${base}/sprints` : `${base}/sprints/${change.slug}`;
        case 'work_package': return `${base}/sprints/${change.sprint}`;
        case 'story': return change.deleted ? `${base}/stories` : `${base}/stories/${change.slug}`;
        case 'roadmap': return change.deleted ? `${base}/roadmaps` : `${base}/roadmaps?roadmap=${change.id}`;
        case 'milestone': return `${base}/roadmaps?roadmap=${change.roadmap}`;
        default: return change.deleted ? `${base}/requests` : `${base}/requests?request=${change.id}`;
    }
}
