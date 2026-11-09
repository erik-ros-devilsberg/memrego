import { describe, it, expect, afterEach, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import { startLive, stopLive, useLive, socketId, onChat } from '../live.js';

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

// A notification: one call's changes in a project.
const event = ({ project = 'alpha', types = ['sprint'] } = {}) => ({
    project,
    messages: ['Something changed'],
    changes: types.map((type, i) => ({ type, id: i + 1, deleted: false, updated_at: '2026-10-01T10:00:00.000000Z' })),
});

describe('live updates', () => {
    afterEach(() => stopLive());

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
