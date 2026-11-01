// Live updates by push. Once someone is signed in, the SPA opens one websocket
// to Reverb and listens on that user's private channel (`user.{id}`). One API
// call sends a user at most one notification, listing what it changed that the
// user may see: { project, messages, changes: [{ type, id, deleted, updated_at,
// slug | sprint, story }] }, never the items. The project layout listens
// (`useLive(projectSlug, refresh)`) and hands each change to its store, which
// fetches what it does not hold yet; pages read the stores.
//
// After a dropped connection comes back, every listener gets `{ resync: true }`
// once: what changed while it was gone was never pushed. Any connected that
// went away counts as a drop, a reconnect too (a phone waking goes connected,
// connecting, connected). A tab shown again after being hidden resyncs once as
// well, while connected (else its reconnect does): a phone suspends the socket
// in the background and pusher-js can still say connected. The socket id goes on
// every write (api.js), so the tab that made a change does not hear it back.
//
// A chat with an agent changing comes as its own event, `chat.changed`
// ({ project, token_id }), to the chat listeners only (`onChat`): it is a pill
// on the header's chat icon, never a line in the event feed.
//
// The connection's state goes to `onLiveConnection` handlers, each change once:
// `{ status: connecting | connected | offline, reason, reconnected }`. Offline
// says why: `unconfigured` (a build without the VITE_REVERB_* values never
// connects), `unavailable` (the server cannot be reached) or `dropped`; a
// connecting after a drop says `dropped` too.
import { onMounted, onUnmounted } from 'vue';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { apiPost, setSocketIdProvider } from './api.js';

let echo = null;
let unwatchTab = null;
const listeners = new Set();
const received = new Set();
const chatListeners = new Set();
const connectionHandlers = new Set();
let connection = null;

function report(status, { reason = null, reconnected = false } = {}) {
    if (connection?.status === status && connection.reason === reason && connection.reconnected === reconnected) {
        return;
    }
    connection = { status, reason, reconnected };
    connectionHandlers.forEach((handler) => handler(connection));
}

// Echo against this app's Reverb; private channels are authorised through the
// SPA's own session (api.js primes CSRF and sends the cookie). Without a key
// and host there is nothing to connect to: null.
function createReverbEcho() {
    const env = import.meta.env;
    if (!env.VITE_REVERB_APP_KEY || !env.VITE_REVERB_HOST) {
        return null;
    }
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
    const current = createEcho();
    if (!current) {
        report('offline', { reason: 'unconfigured' });
        return;
    }
    echo = current;
    report('connecting');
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
    unwatchTab = watchTab();
    echo.connector.onConnectionChange((status) => {
        if (echo !== current) {
            return;
        }
        if (status === 'connected') {
            if (connected && !dropped) {
                return; // Echo tells a connect more than once
            }
            report('connected', { reconnected: dropped });
            if (dropped) {
                resync();
            }
            connected = true;
            dropped = false;
        } else if (status === 'connecting') {
            dropped = connected;
            report('connecting', { reason: dropped ? 'dropped' : null });
        } else {
            dropped = connected;
            report('offline', { reason: status === 'failed' ? 'unavailable' : 'dropped' });
        }
    });
}

function resync() {
    listeners.forEach((listener) => listener.resync());
    chatListeners.forEach((handler) => handler({ resync: true }));
}

function watchTab() {
    let hidden = false;
    const onVisibility = () => {
        if (document.visibilityState === 'hidden') {
            hidden = true;
            return;
        }
        if (hidden && connection?.status === 'connected') {
            resync();
        }
        hidden = false;
    };
    document.addEventListener('visibilitychange', onVisibility);
    return () => document.removeEventListener('visibilitychange', onVisibility);
}

export function stopLive() {
    connection = null;
    unwatchTab?.();
    unwatchTab = null;
    if (!echo) {
        return;
    }
    const closing = echo;
    echo = null;
    closing.leaveAllChannels();
    closing.disconnect();
}

export function socketId() {
    return echo?.socketId() ?? null;
}

setSocketIdProvider(socketId);

// The connection's state, for the header's event log.
export function onLiveConnection(handler) {
    connectionHandlers.add(handler);
    return () => connectionHandlers.delete(handler);
}

// Every pushed change, whatever its project, for the header's event log.
export function onLiveEvent(handler) {
    received.add(handler);
    return () => received.delete(handler);
}

// Every chat change, and `{ resync: true }` after a dropped connection or a
// hidden tab shown again.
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
