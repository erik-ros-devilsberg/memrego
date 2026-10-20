import { describe, it, expect, afterEach, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import { startLive, stopLive, useLive, socketId } from '../live.js';

// A stand-in for Echo: records the channel and handler, and lets a test push
// an event or change the connection state.
function fakeEcho() {
    const fake = {
        channelName: null,
        eventName: null,
        handler: null,
        connectionHandler: null,
        left: false,
        disconnected: false,
        private(name) {
            fake.channelName = name;
            return { listen: (event, handler) => { fake.eventName = event; fake.handler = handler; } };
        },
        connector: { onConnectionChange: (handler) => { fake.connectionHandler = handler; } },
        socketId: () => '123.456',
        leaveAllChannels: () => { fake.left = true; },
        disconnect: () => { fake.disconnected = true; },
    };
    return fake;
}

function host(projectSlug, refresh, kinds) {
    return mount(defineComponent({
        setup() {
            useLive(projectSlug, refresh, kinds);
            return () => h('div');
        },
    }));
}

const event = (overrides = {}) => ({ project: 'alpha', kind: 'sprint', action: 'updated', id: 1, ...overrides });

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

    it('only passes the kinds a listener asked for', () => {
        const echo = fakeEcho();
        startLive(7, { createEcho: () => echo });
        const refresh = vi.fn();
        host('alpha', refresh, ['request']);

        echo.handler(event({ kind: 'sprint' }));
        echo.handler(event({ kind: 'request' }));

        expect(refresh).toHaveBeenCalledTimes(1);
        expect(refresh).toHaveBeenCalledWith(event({ kind: 'request' }));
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
        host('alpha', refresh, ['request']);

        echo.connectionHandler('connected');
        expect(refresh).not.toHaveBeenCalled(); // the first connect missed nothing

        echo.connectionHandler('disconnected');
        echo.connectionHandler('connected');
        expect(refresh).toHaveBeenCalledWith({ resync: true });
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
