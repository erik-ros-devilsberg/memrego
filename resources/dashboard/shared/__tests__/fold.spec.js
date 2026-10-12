import { describe, it, expect, afterEach } from 'vitest';
import { closesFold } from '../fold.js';

function body(html) {
    const el = document.createElement('div');
    el.className = 'fold__body';
    el.innerHTML = html;
    document.body.appendChild(el);
    return el;
}

const click = (target, currentTarget) => ({ target, currentTarget });

describe('fold', () => {
    afterEach(() => { document.body.innerHTML = ''; });

    it('closes on a click on the body or its plain text', () => {
        const el = body('<p class="prose">Some text</p>');
        expect(closesFold(click(el, el))).toBe(true);
        expect(closesFold(click(el.querySelector('p'), el))).toBe(true);
    });

    it('leaves buttons, links and fields inside the body to do their own job', () => {
        const el = body(`
            <button><svg><path></path></svg></button>
            <a href="/x">link</a>
            <input />
            <select></select>
            <textarea></textarea>
            <label>label</label>
        `);
        for (const sel of ['button', 'path', 'a', 'input', 'select', 'textarea', 'label']) {
            expect(closesFold(click(el.querySelector(sel), el))).toBe(false);
        }
    });

    it('ignores clicks inside a dialog opened from the body', () => {
        const el = body('<div class="modal-overlay"><div class="modal" role="dialog"><p>text</p></div></div>');
        expect(closesFold(click(el.querySelector('p'), el))).toBe(false);
        expect(closesFold(click(el.querySelector('.modal-overlay'), el))).toBe(false);
    });
});

describe('fold, when a control re-renders during its own click', () => {
    afterEach(() => { document.body.innerHTML = ''; });

    it('stays open although the clicked button is gone by the time the body hears the click', () => {
        const el = body('<div class="row"><button type="button">Edit</button></div>');
        const button = el.querySelector('button');
        let closes = null;
        // The button's handler swaps the row (as Vue does when editing starts)...
        button.addEventListener('click', () => { el.querySelector('.row').innerHTML = '<input />'; });
        // ...and the body decides afterwards, as the fold's own listener does.
        el.addEventListener('click', (event) => { closes = closesFold(event); });

        button.click();

        expect(closes).toBe(false);
    });

    it('still closes on a click on the bare body', () => {
        const el = body('<p class="prose">Text</p>');
        let closes = null;
        el.addEventListener('click', (event) => { closes = closesFold(event); });

        el.querySelector('p').click();

        expect(closes).toBe(true);
    });
});
