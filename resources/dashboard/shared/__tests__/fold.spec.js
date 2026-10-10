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
