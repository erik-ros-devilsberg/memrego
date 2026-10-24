// Registers the service worker (public/sw.js) that makes the dashboard
// installable and shows the offline page. Production builds only: under the
// Vite dev server and in tests nothing registers, so HMR never meets a worker.
// It waits for the page load so it does not compete with the app's boot.
export function registerServiceWorker({
    production = import.meta.env.PROD,
    window: target = window,
    navigator: nav = navigator,
} = {}) {
    if (!production || !('serviceWorker' in nav)) {
        return;
    }

    target.addEventListener('load', () => {
        // A failed registration costs installability and the offline page, not
        // the app, so there is nothing to tell the user.
        nav.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    });
}
