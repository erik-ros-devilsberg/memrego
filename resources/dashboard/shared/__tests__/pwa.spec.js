import { describe, it, expect, vi } from 'vitest';
import { registerServiceWorker } from '../pwa.js';

function browser({ serviceWorker = true, register = vi.fn(async () => ({})) } = {}) {
    const target = new EventTarget();

    return {
        register,
        window: target,
        navigator: serviceWorker ? { serviceWorker: { register } } : {},
        load: () => target.dispatchEvent(new Event('load')),
    };
}

describe('registerServiceWorker', () => {
    it('registers the root worker once the page has loaded, in a production build', async () => {
        const b = browser();

        registerServiceWorker({ production: true, window: b.window, navigator: b.navigator });
        expect(b.register).not.toHaveBeenCalled();
        b.load();

        expect(b.register).toHaveBeenCalledWith('/sw.js', { scope: '/' });
    });

    it('registers nothing outside a production build', () => {
        const b = browser();

        registerServiceWorker({ production: false, window: b.window, navigator: b.navigator });
        b.load();

        expect(b.register).not.toHaveBeenCalled();
    });

    it('registers nothing by default under test', () => {
        const register = vi.spyOn(navigator.serviceWorker ?? { register() {} }, 'register');

        registerServiceWorker();
        window.dispatchEvent(new Event('load'));

        expect(register).not.toHaveBeenCalled();
    });

    it('does nothing where the browser has no service workers', () => {
        const b = browser({ serviceWorker: false });

        expect(() => {
            registerServiceWorker({ production: true, window: b.window, navigator: b.navigator });
            b.load();
        }).not.toThrow();
    });

    it('keeps the app running when registration fails', async () => {
        const b = browser({ register: vi.fn(async () => { throw new Error('SecurityError'); }) });

        registerServiceWorker({ production: true, window: b.window, navigator: b.navigator });
        b.load();
        await Promise.resolve();

        expect(b.register).toHaveBeenCalled();
    });
});
