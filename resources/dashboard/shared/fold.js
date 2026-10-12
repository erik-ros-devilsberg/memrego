// A fold-out list item closes on a click on its open body, but only a click on
// the body itself: controls inside keep their own job, a dialog opened from the
// body (rendered inside it) never closes it, and selecting text is not a click.
//
// The check reads the click's path as it was when the click started
// (`composedPath()`), not the page as it is now: a control's own handler may
// already have re-rendered it away (the edit pen swaps the row for a form), and
// a detached control would otherwise read as a click on empty space.
const KEEPS_OPEN = 'button, a, input, select, textarea, label, .modal-overlay, [role="dialog"]';

export function closesFold(event) {
    const path = event.composedPath?.() ?? [];
    for (const node of path) {
        if (node === event.currentTarget) break;
        if (node instanceof Element && node.matches(KEEPS_OPEN)) return false;
    }
    if (!path.length) {
        const control = event.target instanceof Element ? event.target.closest(KEEPS_OPEN) : null;
        if (control && event.currentTarget.contains(control)) return false;
    }
    return !window.getSelection?.()?.toString();
}
