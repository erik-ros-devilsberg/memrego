import { nextTick, onBeforeUnmount, reactive } from 'vue';

// A header menu behind a button: a press outside `root` closes it, and Escape
// closes it and hands focus back to `button`. `onOpen` runs once the panel is
// rendered, to focus its first item. Both are template refs.
export function useMenu(root, { button = null, onOpen = null } = {}) {
    const menu = reactive({ open: false });

    // The listener only exists while the menu is open.
    function onOutside(event) {
        if (!root.value?.contains(event.target)) close();
    }

    async function open() {
        menu.open = true;
        document.addEventListener('mousedown', onOutside);
        await nextTick();
        onOpen?.();
    }

    function close({ refocus = false } = {}) {
        menu.open = false;
        document.removeEventListener('mousedown', onOutside);
        if (refocus) button?.value?.focus();
    }

    const toggle = () => (menu.open ? close() : open());

    function onKeydown(event) {
        if (event.key === 'Escape') close({ refocus: true });
    }

    onBeforeUnmount(() => close());

    return { menu, open, close, toggle, onKeydown };
}
