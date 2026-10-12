// Finds what breaks the layout on the current page: the page scrolling
// sideways, or a control (button, pill, field, title, image) sticking out of
// its card, modal, row or the viewport. Runs in the browser (shots/run.mjs
// sends its source); takes `doc` and `win` so it can be tested with fake boxes.
// `viewport` is the width the screen is meant to have; a mobile browser may
// stretch its own innerWidth to fit content that is too wide, hiding overflow.
export function findOverflow(doc, win, viewport = win.innerWidth) {
    const found = [];
    const width = viewport;
    const pageWidth = doc.documentElement.scrollWidth;
    if (pageWidth > width + 1) {
        found.push({ element: 'page', problem: `scrolls sideways: ${pageWidth}px wide in a ${width}px viewport` });
    }

    const describe = (el) => {
        const classes = [...el.classList].map((c) => `.${c}`).join('');
        const text = (el.textContent || el.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
        return `${el.tagName.toLowerCase()}${classes}${text ? ` "${text}"` : ''}`;
    };
    // Only the known sideways scrollers (the tab bars) may hold content past
    // the edge; a scrolling modal overlay does not excuse a too-wide modal.
    const scrollsOnPurpose = (el) => !!el.closest('.tabs');
    const hidden = (el) => {
        const s = win.getComputedStyle(el);
        return s.display === 'none' || s.visibility === 'hidden' || el.closest('.visually-hidden');
    };

    const controls = doc.querySelectorAll('button, .btn, .badge, input, select, textarea, .row__title, .card__title, img, .modal, .menu');
    for (const el of controls) {
        if (hidden(el) || scrollsOnPurpose(el)) continue;
        const r = el.getBoundingClientRect();
        if (r.width === 0) continue;
        let container = el.parentElement?.closest('.card, .modal, .row, .fold__body, .menu');
        // An overlay floats over the page: only containers inside it count.
        const overlay = el.closest('.modal-overlay');
        if (container && overlay && !overlay.contains(container)) container = null;
        if (container) {
            const c = container.getBoundingClientRect();
            if (r.right > c.right + 1 || r.left < c.left - 1) {
                found.push({ element: describe(el), container: describe(container).split(' "')[0], problem: `sticks out of its container by ${Math.round(Math.max(r.right - c.right, c.left - r.left))}px` });
                continue;
            }
        }
        const s = win.getComputedStyle(el);
        if (el.clientWidth && el.scrollWidth > el.clientWidth + 1 && s.overflowX === 'visible' && s.textOverflow !== 'ellipsis') {
            found.push({ element: describe(el), problem: `its text runs ${el.scrollWidth - el.clientWidth}px out of it` });
            continue;
        }
        if (r.right > width + 1 || r.left < -1) {
            found.push({ element: describe(el), problem: `sticks out of the viewport by ${Math.round(Math.max(r.right - width, -r.left))}px` });
        }
    }
    return found;
}
