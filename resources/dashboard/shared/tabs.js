// The tabs of a dialog on an item that has comments: its details, and the
// comments with their number once there are any.
export const detailsAndComments = (item) => [
    { key: 'details', label: 'Details' },
    { key: 'comments', label: 'Comments', count: item.comment_count || undefined },
];
