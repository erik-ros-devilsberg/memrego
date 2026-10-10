// Human labels for the per-project role strings the API stores. Shared so the
// project header and the members tab render roles identically.
export const ROLE_LABELS = {
    'product-owner': 'Product owner',
    developer: 'Developer',
    stakeholder: 'Stakeholder',
    admin: 'Admin',
};

export function roleLabel(role) {
    return ROLE_LABELS[role] ?? role;
}
