<script>
// The dashboard's icon set: small 16x16 line glyphs drawn in currentColor, so
// an icon takes the colour of the button it sits in. The markup is static and
// ours, which is what makes v-html safe here.
const ICONS = {
    edit: '<path d="M11.5 2.5l2 2L6 12H4v-2z M10 4l2 2" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
    delete: '<path d="M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.7 8.5h5.6l.7-8.5M7 7v4M9 7v4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
    remove: '<path d="M4 4l8 8M12 4l-8 8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
    archive: '<path d="M2.5 3h11v3h-11zM3.5 6v7h9V6M6.5 8.5h3" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>',
    search: '<circle cx="7" cy="7" r="4.5" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M10.5 10.5L14 14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
    previous: '<path d="M12 4L8 8l4 4M7.5 4L3.5 8l4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
    next: '<path d="M4 4l4 4-4 4M8.5 4l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
    add: '<path d="M8 3v10M3 8h10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
    link: '<path d="M7 9a2.5 2.5 0 0 0 3.5 0l2-2a2.5 2.5 0 0 0-3.5-3.5L8.5 4M9 7a2.5 2.5 0 0 0-3.5 0l-2 2A2.5 2.5 0 0 0 7 12.5l.5-.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>',
    up: '<path d="M4 10l4-4 4 4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
    reopen: '<path d="M3.5 8a4.5 4.5 0 1 0 1.3-3.2M3.5 2.5v2.5H6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
    done: '<path d="M3 8.5l3 3 7-7" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
};

export const ICON_NAMES = Object.keys(ICONS);
</script>

<script setup>
// A decorative glyph: the label belongs to the control around it (see IconButton).
defineProps({
    name: { type: String, required: true, validator: (name) => name in ICONS },
});
</script>

<template>
    <svg class="icon" viewBox="0 0 16 16" aria-hidden="true" v-html="ICONS[name]"></svg>
</template>
