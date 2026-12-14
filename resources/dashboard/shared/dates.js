// Small date helpers shared by the dashboard's lists and detail panels.

const DAY = 24 * 60 * 60 * 1000;

function plural(count, unit) {
    return `${count} ${unit}${count === 1 ? '' : 's'} ago`;
}

// How long ago a timestamp was, in whole days, weeks or months ("3 days ago").
// Anything within the last 24 hours is "today".
export function timeAgo(value, now = new Date()) {
    if (!value) {
        return '';
    }
    const days = Math.floor((now - new Date(value)) / DAY);
    if (days < 1) {
        return 'today';
    }
    if (days < 14) {
        return plural(days, 'day');
    }
    if (days < 60) {
        return plural(Math.floor(days / 7), 'week');
    }
    return plural(Math.floor(days / 30), 'month');
}

// A day and short month in the viewer's locale ("24 Sep").
export function shortDate(value) {
    return value ? new Date(value).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : '';
}

// Today as a plain `Y-m-d` date in the viewer's own timezone (a date input's value).
export function today(now = new Date()) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

// A plain `Y-m-d` date at local midnight, so it never shifts a day by timezone.
function localDay(value) {
    return new Date(`${value}T00:00:00`);
}

// A plain `Y-m-d` date with its year ("15 Jan 2027"): a milestone's target.
export function dayDate(value) {
    return value ? localDay(value).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' }) : '';
}

// A sprint's range ("28 Sep – 2 Oct"), or nothing when a date is missing.
export function dateRange(start, end) {
    if (!start || !end) {
        return '';
    }
    const format = (value) => localDay(value).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
    return `${format(start)} – ${format(end)}`;
}

// Whole days until a sprint's end date: "4 days left", "last day", "2 days over".
export function daysLeft(end, now = new Date()) {
    if (!end) {
        return '';
    }
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const days = Math.round((localDay(end) - today) / DAY);
    if (days === 0) {
        return 'last day';
    }
    const count = Math.abs(days);
    return `${count} day${count === 1 ? '' : 's'} ${days > 0 ? 'left' : 'over'}`;
}
