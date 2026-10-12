import { describe, it, expect } from 'vitest';
import { findOverflow } from './overflow.js';

// jsdom has no layout, so each element gets a fake box.
function box(el, left, right) {
    el.getBoundingClientRect = () => ({ left, right, top: 0, bottom: 10, width: right - left, height: 10 });
    return el;
}

function page(html, width = 390) {
    document.body.innerHTML = html;
    const win = { innerWidth: width, getComputedStyle: (el) => ({ overflowX: el.dataset.scroll ? 'auto' : 'visible', display: 'block', visibility: 'visible' }) };
    Object.defineProperty(document.documentElement, 'scrollWidth', { configurable: true, value: width });
    return win;
}

describe('findOverflow', () => {
    it('finds nothing when everything fits', () => {
        const win = page('<div class="card"><button class="btn">Save</button></div>');
        box(document.querySelector('.card'), 0, 390);
        box(document.querySelector('.btn'), 10, 100);
        expect(findOverflow(document, win)).toEqual([]);
    });

    it('reports a control that sticks out of its card', () => {
        const win = page('<div class="modal"><button class="btn btn--primary">Save</button></div>');
        box(document.querySelector('.modal'), 10, 380);
        box(document.querySelector('.btn'), 300, 420);
        const found = findOverflow(document, win);
        expect(found).toHaveLength(1);
        expect(found[0]).toMatchObject({ element: 'button.btn.btn--primary "Save"', container: 'div.modal' });
    });

    it('reports a page that scrolls sideways', () => {
        const win = page('<div></div>');
        Object.defineProperty(document.documentElement, 'scrollWidth', { configurable: true, value: 450 });
        expect(findOverflow(document, win)).toEqual([{ element: 'page', problem: 'scrolls sideways: 450px wide in a 390px viewport' }]);
    });

    it('ignores what sits inside a sideways scroller on purpose', () => {
        const win = page('<nav class="tabs" data-scroll="1"><a class="tabs__tab">Settings</a></nav>');
        box(document.querySelector('.tabs'), 0, 390);
        box(document.querySelector('.tabs__tab'), 350, 480);
        expect(findOverflow(document, win)).toEqual([]);
    });
});

describe('findOverflow inside overlays and plain buttons', () => {
    it('reports a modal wider than the viewport, although its overlay scrolls', () => {
        const win = page('<div class="modal-overlay" data-scroll="1"><div class="modal"><input class="field__input" /></div></div>');
        box(document.querySelector('.modal-overlay'), 0, 390);
        box(document.querySelector('.modal'), 18, 460);
        box(document.querySelector('input'), 46, 440);
        const found = findOverflow(document, win).map((f) => f.element);
        expect(found).toContain('div.modal');
        expect(found).toContain('input.field__input');
    });

    it('checks any button, not only .btn', () => {
        const win = page('<header><button class="tabs__tab project-switcher__button">A very long project name</button></header>');
        box(document.querySelector('button'), 80, 520);
        expect(findOverflow(document, win)[0]).toMatchObject({ element: 'button.tabs__tab.project-switcher__button "A very long project name"' });
    });
});

describe('findOverflow for text spilling out of its own element', () => {
    it('reports a button whose text runs out of it', () => {
        const win = page('<header><button class="project-switcher__button">A very long project name</button></header>');
        const b = box(document.querySelector('button'), 80, 300);
        Object.defineProperty(b, 'scrollWidth', { value: 420 });
        Object.defineProperty(b, 'clientWidth', { value: 220 });
        expect(findOverflow(document, win)[0]).toMatchObject({ problem: 'its text runs 200px out of it' });
    });
});

describe('findOverflow with a stretched mobile viewport', () => {
    it('measures against the intended width, not a stretched innerWidth', () => {
        const win = page('<header><button>Wide</button></header>', 520);
        box(document.querySelector('button'), 80, 500);
        const found = findOverflow(document, win, 390);
        expect(found[0].problem).toBe('scrolls sideways: 520px wide in a 390px viewport');
        expect(found[1]).toMatchObject({ element: 'button "Wide"', problem: 'sticks out of the viewport by 110px' });
    });
});

describe('findOverflow and overlays inside page cards', () => {
    it('measures a modal against the viewport, not the card it happens to sit in', () => {
        const win = page('<section class="card"><div class="modal-overlay"><div class="modal"><button class="btn">Save</button></div></div></section>');
        box(document.querySelector('.card'), 27, 363);
        box(document.querySelector('.modal-overlay'), 0, 390);
        box(document.querySelector('.modal'), 16, 374);
        box(document.querySelector('.btn'), 300, 360);
        expect(findOverflow(document, win)).toEqual([]);
    });
});
