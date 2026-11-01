import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import { startLive, stopLive, useLive, socketId, onChat, onLiveConnection } from '../live.js';

// A stand-in for Echo: records the channel and handler, and lets a test push
// an event or change the connection state.
function fakeEcho() {
    const fake = {
        channelName: null,
        eventName: null,
        handler: null,
        handlers: {},
        connectionHandler: null,
        left: false,
        disconnected: false,
        private(name) {
            fake.channelName = name;
            const channel = {
                listen: (event, handler) => {
                    fake.handlers[event] = handler;
                    if (event === '.project.changed') {
                        fake.eventName = event;
                        fake.handler = handler;
                    }
                    return channel;
                },
            };
            return channel;
        },
        connector: { onConnectionChange: (handler) => { fake.connectionHandler = handler; } },
        socketId: () => '123.456',
        leaveAllChannels: () => { fake.left = true; },
        disconnect: () => { fake.disconnected = true; },
    };
    return fake;
}

function host(projectSlug, refresh) {
    return mount(defineComponent({
        setup() {
            useLive(projectSlug, refresh);
            return () => h('div');
        },
    }));
}

// The tab hidden or shown, as the browser tells it.
function setVisibility(state) {
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => state });
    document.dispatchEvent(new Event('visibilitychange'));
}

// A notification: one call's changes in a project.
const event = ({ project = 'alpha', types = ['sprint'] } = {}) => ({
    project,
    messages: ['Something changed'],
    changes: types.map((type, i) => ({ type, id: i + 1, deleted: false, updated_at: '2026-10-01T10:00:00.000000Z' })),
});

describe('live updates', () => {
    afterEach(() => {
        stopLive();
        setVisibility('visible');
    });

    it('listens on the signed-in user\'s own channel', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });

        expect(echo.channelName).toBe('user.7');
        expect(echo.eventName).toBe('.project.changed');
    });

    it('hands a pushed change to the mounted listeners of its project', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const alpha = vi.fn();
        const beta = vi.fn();
        host('alpha', alpha);
        host('beta', beta);

        echo.handler(event());

        expect(alpha).toHaveBeenCalledWith(event());
        expect(beta).not.toHaveBeenCalled();
    });

    it('stops handing changes to a listener once it unmounts', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh).unmount();

        echo.handler(event());

        expect(refresh).not.toHaveBeenCalled();
    });

    it('asks every listener to reload after the connection comes back', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh);

        echo.connectionHandler('connected');
        expect(refresh).not.toHaveBeenCalled(); // the first connect missed nothing

        echo.connectionHandler('disconnected');
        echo.connectionHandler('connected');
        expect(refresh).toHaveBeenCalledWith({ resync: true });
    });

    it('hands a chat change to the chat listeners only, never to the project listeners', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh);
        const chat = vi.fn();
        const off = onChat(chat);

        echo.handlers['.chat.changed']({ project: 'alpha', token_id: 3 });

        expect(chat).toHaveBeenCalledWith({ project: 'alpha', token_id: 3 });
        expect(refresh).not.toHaveBeenCalled();

        off();
        echo.handlers['.chat.changed']({ project: 'alpha', token_id: 3 });
        expect(chat).toHaveBeenCalledTimes(1);
    });

    it('asks the chat listeners to reload after the connection comes back', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const chat = vi.fn();
        const off = onChat(chat);

        echo.connectionHandler('connected');
        echo.connectionHandler('disconnected');
        echo.connectionHandler('connected');

        expect(chat).toHaveBeenCalledWith({ resync: true });
        off();
    });

    it('reloads after a connection that went connecting and came back (a phone waking)', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh);
        echo.connectionHandler('connected');

        echo.connectionHandler('connecting');
        echo.connectionHandler('connected');

        expect(refresh).toHaveBeenCalledTimes(1);
        expect(refresh).toHaveBeenCalledWith({ resync: true });
    });

    it('reloads once when a hidden tab is shown again', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh);
        echo.connectionHandler('connected');

        setVisibility('hidden');
        expect(refresh).not.toHaveBeenCalled();
        setVisibility('visible');
        setVisibility('visible');

        expect(refresh).toHaveBeenCalledTimes(1);
        expect(refresh).toHaveBeenCalledWith({ resync: true });
    });

    it('leaves a shown tab to its reconnect when the connection is not up', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh);
        echo.connectionHandler('connected');

        setVisibility('hidden');
        echo.connectionHandler('disconnected');
        setVisibility('visible');
        expect(refresh).not.toHaveBeenCalled();

        echo.connectionHandler('connected');
        expect(refresh).toHaveBeenCalledTimes(1);
    });

    it('stops watching the tab once signed out', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh);
        echo.connectionHandler('connected');
        stopLive();

        setVisibility('hidden');
        setVisibility('visible');

        expect(refresh).not.toHaveBeenCalled();
    });

    it('knows its socket id while connected, so the API can skip this tab', () => {
        expect(socketId()).toBeNull();
        startLive(7, { createEcho: () => fakeEcho() });

        expect(socketId()).toBe('123.456');
    });

    it('disconnects on sign out', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });

        stopLive();

        expect(echo.left).toBe(true);
        expect(echo.disconnected).toBe(true);
        expect(socketId()).toBeNull();
    });
});

describe('the connection state', () => {
    let states;
    let off;
    beforeEach(() => {
        states = [];
        off = onLiveConnection((state) => states.push(state));
    });
    afterEach(() => {
        stopLive();
        off();
        vi.unstubAllEnvs();
    });

    const offline = (reason) => ({ status: 'offline', reason, reconnected: false });

    it('is offline, not set up, for a build without the Reverb values', () => {
        vi.stubEnv('VITE_REVERB_APP_KEY', '');
        vi.stubEnv('VITE_REVERB_HOST', '');

        startLive(7);

        expect(states).toEqual([offline('unconfigured')]);
        expect(socketId()).toBeNull();
    });

    it('is connecting from the start, then connected', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        expect(states).toEqual([{ status: 'connecting', reason: null, reconnected: false }]);

        echo.connectionHandler('connected');
        expect(states.at(-1)).toEqual({ status: 'connected', reason: null, reconnected: false });
    });

    it('is offline, unavailable, when the server cannot be reached', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });

        echo.connectionHandler('failed');

        expect(states.at(-1)).toEqual(offline('unavailable'));
    });

    it('is offline, dropped, when an open connection goes', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        echo.connectionHandler('connected');

        echo.connectionHandler('disconnected');

        expect(states.at(-1)).toEqual(offline('dropped'));
    });

    it('says a connection that comes back is reconnected', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        echo.connectionHandler('connected');
        echo.connectionHandler('disconnected');

        echo.connectionHandler('connected');

        expect(states.at(-1)).toEqual({ status: 'connected', reason: null, reconnected: true });
    });

    it('tells each state once, however often Echo repeats it', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });

        echo.connectionHandler('connected');
        echo.connectionHandler('connected');

        expect(states.map((state) => state.status)).toEqual(['connecting', 'connected']);
    });

    it('tells nothing once signed out', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        echo.connectionHandler('connected');
        stopLive();

        echo.connectionHandler('disconnected');

        expect(states.at(-1).status).toBe('connected');
    });
});
