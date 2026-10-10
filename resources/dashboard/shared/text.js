// Small text helpers shared by the dashboard's story authoring UI.

// Derive a URL-ish slug from a free-text title: lowercase, spaces to hyphens,
// drop anything that is not a-z/0-9/hyphen, and collapse repeated hyphens.
export function slugify(title) {
    return title
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

// The items of a markdown list ("- one" or "* one" per line), for reading
// acceptance criteria as a list. A line without a marker is an item too; blank
// lines are dropped.
export function listItems(text) {
    return String(text ?? '')
        .split('\n')
        .map((line) => line.trim().replace(/^[-*]\s+/, ''))
        .filter(Boolean);
}
