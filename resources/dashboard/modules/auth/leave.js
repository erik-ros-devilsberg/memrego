// A full page load to `url`: drops every store, so nothing of the last user's
// data survives signing out. Its own module so tests can replace it.
export function leave(url) {
    window.location.assign(url);
}
