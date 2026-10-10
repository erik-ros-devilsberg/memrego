import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import { usePolling, POLL_INTERVAL } from '../polling.js';

function setHidden(hidden) {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
    document.dispatchEvent(new Event('visibilitychange'));
}

function host(refresh) {
    return mount(defineComponent({
        setup() {
            usePolling(refresh);
            return () => h('div');
        },
    }));
}

describe('usePolling', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        setHidden(false);
    });
    afterEach(() => {
        vi.useRealTimers();
        setHidden(false);
    });

    it('refreshes about every ten seconds, not at once', async () => {
        const refresh = vi.fn(async () => {});
        host(refresh);

        expect(POLL_INTERVAL).toBe(10000);
        expect(refresh).not.toHaveBeenCalled();
        await vi.advanceTimersByTimeAsync(POLL_INTERVAL);
        expect(refresh).toHaveBeenCalledTimes(1);
        await vi.advanceTimersByTimeAsync(POLL_INTERVAL);
        expect(refresh).toHaveBeenCalledTimes(2);
    });

    it('pauses while the tab is hidden and catches up when it shows again', async () => {
        const refresh = vi.fn(async () => {});
        host(refresh);

        setHidden(true);
        await vi.advanceTimersByTimeAsync(POLL_INTERVAL * 3);
        expect(refresh).not.toHaveBeenCalled();

        setHidden(false);
        await vi.advanceTimersByTimeAsync(0);
        expect(refresh).toHaveBeenCalledTimes(1);
    });

    it('skips a tick while the previous refresh is still running', async () => {
        let finish;
        const refresh = vi.fn(() => new Promise((resolve) => { finish = resolve; }));
        host(refresh);

        await vi.advanceTimersByTimeAsync(POLL_INTERVAL * 2);
        expect(refresh).toHaveBeenCalledTimes(1);
        finish();
        await vi.advanceTimersByTimeAsync(POLL_INTERVAL);
        expect(refresh).toHaveBeenCalledTimes(2);
    });

    it('stops when the component unmounts', async () => {
        const refresh = vi.fn(async () => {});
        const wrapper = host(refresh);

        wrapper.unmount();
        await vi.advanceTimersByTimeAsync(POLL_INTERVAL * 2);
        setHidden(false);
        await vi.advanceTimersByTimeAsync(0);
        expect(refresh).not.toHaveBeenCalled();
    });

    it('keeps polling after a failed refresh', async () => {
        const refresh = vi.fn(async () => { throw new Error('offline'); });
        host(refresh);

        await vi.advanceTimersByTimeAsync(POLL_INTERVAL * 2);
        expect(refresh).toHaveBeenCalledTimes(2);
    });
});
