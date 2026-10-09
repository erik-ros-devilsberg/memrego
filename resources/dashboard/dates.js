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

// A plain `Y-m-d` date at local midnight, so it never shifts a day by timezone.
function localDay(value) {
    return new Date(`${value}T00:00:00`);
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

// Where today falls in a sprint's timebox, both ends included. `day` is the
// day of the sprint (0 before it starts, capped at `total`), `before` the days
// until it starts, `left` the days after today, `over` the days past its end,
// and `percent` how much of the timebox has gone. Null without both dates.
export function timebox(start, end, now = new Date()) {
    if (!start || !end) {
        return null;
    }
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const total = Math.round((localDay(end) - localDay(start)) / DAY) + 1;
    const offset = Math.round((today - localDay(start)) / DAY);
    if (offset < 0) {
        return { day: 0, total, left: total, before: -offset, over: 0, percent: 0 };
    }
    const day = Math.min(offset + 1, total);
    return {
        day,
        total,
        left: Math.max(0, total - offset - 1),
        before: 0,
        over: Math.max(0, offset + 1 - total),
        percent: Math.round((day / total) * 100),
    };
}
