// One page of a list that is held whole (the stores hold every row of the
// project): the rows on it, the page shown (a page that no longer exists falls
// back to the last), the last page, and "11–20 of 23" (empty for no rows).
export function pageOf(rows, page, size = 10) {
    const lastPage = Math.max(1, Math.ceil(rows.length / size));
    const current = Math.min(Math.max(1, Number(page) || 1), lastPage);
    const start = (current - 1) * size;
    const shown = rows.slice(start, start + size);
    return {
        rows: shown,
        page: current,
        lastPage,
        range: rows.length ? `${start + 1}–${start + shown.length} of ${rows.length}` : '',
    };
}
