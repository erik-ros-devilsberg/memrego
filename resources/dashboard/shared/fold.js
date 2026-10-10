// A fold-out list item closes on a click on its open body, but only a click on
// the body itself: controls inside keep their own job, a dialog opened from the
// body (rendered inside it) never closes it, and selecting text is not a click.
const KEEPS_OPEN = 'button, a, input, select, textarea, label, .modal-overlay, [role="dialog"]';

export function closesFold(event) {
    const control = event.target instanceof Element ? event.target.closest(KEEPS_OPEN) : null;
    if (control && event.currentTarget.contains(control)) return false;
    return !window.getSelection?.()?.toString();
}
