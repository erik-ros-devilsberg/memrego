<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { closed, isTop, opened } from '../openPopUps.js';

// The one pop-up window: every dialog, picker and confirmation renders in it.
// Escape (the top one only), the close button and a click outside all ask to
// close; the caller decides. A class or `data-dialog` given to it lands on the
// window itself.
defineOptions({ inheritAttrs: false });

defineProps({
    // The heading, and the window's name for a screen reader.
    title: { type: String, required: true },
    // Off where the content is its own heading (the lightbox).
    heading: { type: Boolean, default: true },
    role: { type: String, default: 'dialog' },
});

const emit = defineEmits(['close']);

const id = Symbol('pop-up');
opened(id);

function onKey(event) {
    if (event.key === 'Escape' && isTop(id)) {
        emit('close');
    }
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    closed(id);
    document.removeEventListener('keydown', onKey);
});
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" :role="role" aria-modal="true" :aria-label="title" v-bind="$attrs">
            <button type="button" class="modal__close" aria-label="Close" data-action="close" @click="emit('close')">&times;</button>
            <h3 v-if="heading" class="modal__heading">{{ title }}</h3>
            <slot />
        </div>
    </div>
</template>
