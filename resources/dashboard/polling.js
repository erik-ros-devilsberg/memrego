// Live updates without extra infrastructure: a component that shows shared
// state calls `usePolling(refresh)` and gets `refresh` about every ten seconds
// while it is mounted. A hidden tab does not poll; it refreshes once as soon as
// it shows again. A tick is skipped while the previous refresh still runs, and
// a failed refresh is ignored (the next tick tries again).
//
// `refresh` should use the stores' silent loads, which never flag loading or
// error, so a list keeps its open item and a half-typed form keeps its text.
import { onMounted, onUnmounted } from 'vue';

export const POLL_INTERVAL = 10000;

export function usePolling(refresh, { interval = POLL_INTERVAL } = {}) {
    let timer = null;
    let running = false;

    async function tick() {
        if (running || document.hidden) {
            return;
        }
        running = true;
        try {
            await refresh();
        } catch {
            // The next tick tries again.
        } finally {
            running = false;
        }
    }

    function onVisibility() {
        if (!document.hidden) {
            tick();
        }
    }

    onMounted(() => {
        timer = setInterval(tick, interval);
        document.addEventListener('visibilitychange', onVisibility);
    });

    onUnmounted(() => {
        clearInterval(timer);
        document.removeEventListener('visibilitychange', onVisibility);
    });
}
