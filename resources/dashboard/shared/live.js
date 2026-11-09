// Live updates by push. Once someone is signed in, the SPA opens one websocket
// to Reverb and listens on that user's private channel (`user.{id}`). One API
// call sends a user at most one notification, listing what it changed that the
// user may see: { project, messages, changes: [{ type, id, deleted, updated_at,
// slug | sprint, story }] }, never the items. The project layout listens
// (`useLive(projectSlug, refresh)`) and hands each change to its store, which
// fetches what it does not hold yet; pages read the stores.
//
// After a dropped connection comes back, every listener gets `{ resync: true }`
// once: what changed while it was gone was never pushed. The socket id goes on
// every write (api.js), so the tab that made a change does not hear it back.
//
// A chat with an agent changing comes as its own event, `chat.changed`
// ({ project, token_id }), to the chat listeners only (`onChat`): it is a pill
// on the header's chat icon, never a line in the event feed.
import { onMounted, onUnmounted } from 'vue';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { apiPost, setSocketIdProvider } from './api.js';

let echo = null;
const listeners = new Set();
const received = new Set();
const chatListeners = new Set();

// Echo against this app's Reverb; private channels are authorised through the
// SPA's own session (api.js primes CSRF and sends the cookie).
function createReverbEcho() {
    const env = import.meta.env;
    const tls = (env.VITE_REVERB_SCHEME ?? 'https') === 'https';
    return new Echo({
        broadcaster: 'reverb',
        Pusher,
        key: env.VITE_REVERB_APP_KEY,
        wsHost: env.VITE_REVERB_HOST,
        wsPort: env.VITE_REVERB_PORT ?? 80,
        wssPort: env.VITE_REVERB_PORT ?? 443,
        forceTLS: tls,
        enabledTransports: ['ws', 'wss'],
        withoutInterceptors: true,
        channelAuthorization: {
            customHandler: ({ socketId: id, channelName }, callback) => {
                apiPost('/api/broadcasting/auth', { socket_id: id, channel_name: channelName })
                    .then((auth) => callback(null, auth))
                    .catch((error) => callback(error, null));
            },
        },
    });
}

export function startLive(userId, { createEcho = createReverbEcho } = {}) {
    stopLive();
    echo = createEcho();
    echo.private(`user.${userId}`)
        .listen('.project.changed', (event) => {
            listeners.forEach((listener) => listener.take(event));
            received.forEach((handler) => handler(event));
        })
        .listen('.chat.changed', (event) => {
            chatListeners.forEach((handler) => handler(event));
        });
    let connected = false;
    let dropped = false;
    echo.connector.onConnectionChange((status) => {
        if (status === 'connected') {
            if (dropped) {
                listeners.forEach((listener) => listener.resync());
                chatListeners.forEach((handler) => handler({ resync: true }));
            }
            connected = true;
            dropped = false;
        } else if (connected && status !== 'connecting') {
            dropped = true;
        }
    });
}

export function stopLive() {
    if (!echo) {
        return;
    }
    echo.leaveAllChannels();
    echo.disconnect();
    echo = null;
}

export function socketId() {
    return echo?.socketId() ?? null;
}

setSocketIdProvider(socketId);

// Every pushed change, whatever its project, for the header's event log.
export function onLiveEvent(handler) {
    received.add(handler);
    return () => received.delete(handler);
}

// Every chat change, and `{ resync: true }` after a dropped connection.
export function onChat(handler) {
    chatListeners.add(handler);
    return () => chatListeners.delete(handler);
}

export function useLive(projectSlug, refresh) {
    const listener = {
        take(notification) {
            if (notification.project === projectSlug) {
                refresh(notification);
            }
        },
        resync() {
            refresh({ resync: true });
        },
    };
    onMounted(() => listeners.add(listener));
    onUnmounted(() => listeners.delete(listener));
}
