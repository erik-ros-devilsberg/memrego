import { ref, watch } from 'vue';

// A value remembered for the browser session (sessionStorage): a chosen tab,
// the open story. Storage may be unavailable (private mode, blocked site
// data); the value then lives in memory only.
export function sessionRef(key, fallback) {
    const value = ref(read(key, fallback));
    watch(value, (next) => {
        try {
            sessionStorage.setItem(key, JSON.stringify(next));
        } catch {
            // Not remembered; the page works the same.
        }
    });
    return value;
}

function read(key, fallback) {
    try {
        const stored = sessionStorage.getItem(key);
        return stored === null ? fallback : JSON.parse(stored);
    } catch {
        return fallback;
    }
}
