// Small text helpers shared by the dashboard.

// How a person whose account was deleted is named: what they wrote stays, the
// reference to them is null.
export const DELETED_USER = 'Deleted user';

// Who wrote a comment or a message: the person, or the agent and the person it
// acts for ("Builder for Ada"). `nobody` names a person whose account is gone.
export function writtenBy(item, nobody = DELETED_USER) {
    const person = item.author?.name ?? nobody;
    return item.agent ? `${item.agent} for ${person}` : person;
}

// Derive a URL-ish slug from a free-text title: lowercase, spaces to hyphens,
// drop anything that is not a-z/0-9/hyphen, and collapse repeated hyphens.
export function slugify(title) {
    return title
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

// The items of an edited list worth saving (the Definition of Done, a story's
// acceptance criteria): trimmed, the empty ones dropped.
export function keptItems(items) {
    return items.map((item) => item.trim()).filter(Boolean);
}

// The first validation message on the acceptance criteria: the list itself
// (`acceptance_criteria`) or one of its items (`acceptance_criteria.2`).
export function criteriaError(errors) {
    return Object.entries(errors).find(([field]) => field.split('.')[0] === 'acceptance_criteria')?.[1][0] ?? null;
}
