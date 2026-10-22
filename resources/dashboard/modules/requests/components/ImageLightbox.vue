<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import IconButton from '../../../shared/components/IconButton.vue';

// A request's images, one at a time, large over the page. Previous and next
// sit left and right of the image (disabled at either end), and they or the
// arrow keys step through the images without closing; Escape, the close
// button or a click beside the image closes it. An image that no longer loads
// (its signed link expired) is reported as `stale`, so fresh links can be fetched.
const props = defineProps({
    images: { type: Array, required: true },
    start: { type: Number, default: 0 },
});

const emit = defineEmits(['close', 'stale']);

const index = ref(Math.min(Math.max(props.start, 0), props.images.length - 1));
const image = computed(() => props.images[index.value]);
const count = computed(() => props.images.length);

function step(by) {
    index.value = Math.min(Math.max(index.value + by, 0), count.value - 1);
}

function onKey(event) {
    if (event.key === 'Escape') emit('close');
    else if (event.key === 'ArrowRight') step(1);
    else if (event.key === 'ArrowLeft') step(-1);
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal modal--image" role="dialog" aria-modal="true" :aria-label="`Image ${index + 1} of ${count}`">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <div class="modal__stage">
                <IconButton v-if="count > 1" icon="previous" label="Previous image" :disabled="index === 0" @click="step(-1)" />
                <img class="modal__image" :src="image.url" :alt="`Image ${index + 1}`" @error="emit('stale')" />
                <IconButton v-if="count > 1" icon="next" label="Next image" :disabled="index === count - 1" @click="step(1)" />
            </div>
            <p v-if="count > 1" class="modal__caption row__meta">Image {{ index + 1 }} of {{ count }}</p>
        </div>
    </div>
</template>
