<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import IconButton from '../../../shared/components/IconButton.vue';
import PopUp from '../../../shared/components/PopUp.vue';

// A request's images, one at a time, large over the page. Previous and next
// sit left and right of the image (disabled at either end), and they or the
// arrow keys step through the images without closing. The shown image is the
// caller's (`index`); a step asks for another one (`view`).
const props = defineProps({
    images: { type: Array, required: true },
    index: { type: Number, required: true },
});

const emit = defineEmits(['close', 'view']);

const count = computed(() => props.images.length);
const shown = computed(() => Math.min(Math.max(props.index, 0), count.value - 1));
const image = computed(() => props.images[shown.value]);

function step(by) {
    emit('view', Math.min(Math.max(shown.value + by, 0), count.value - 1));
}

function onKey(event) {
    if (event.key === 'ArrowRight') step(1);
    else if (event.key === 'ArrowLeft') step(-1);
}
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <PopUp class="modal--image" :title="`Image ${shown + 1} of ${count}`" :heading="false" @close="emit('close')">
        <div class="modal__stage">
            <IconButton v-if="count > 1" icon="previous" label="Previous image" :disabled="shown === 0" data-action="previous-image" @click="step(-1)" />
            <img class="modal__image" :src="image.url" :alt="`Image ${shown + 1}`" />
            <IconButton v-if="count > 1" icon="next" label="Next image" :disabled="shown === count - 1" data-action="next-image" @click="step(1)" />
        </div>
        <p v-if="count > 1" class="modal__caption row__meta">Image {{ shown + 1 }} of {{ count }}</p>
    </PopUp>
</template>
