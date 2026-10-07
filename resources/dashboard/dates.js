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
