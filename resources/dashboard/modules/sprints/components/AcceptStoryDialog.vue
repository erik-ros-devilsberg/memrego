<script setup>
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue';
import AcceptanceChecklist from './AcceptanceChecklist.vue';

// The product owner's acceptance of a finished story, checked against its own
// acceptance criteria and then the project's Definition of Done
// (AcceptanceChecklist): Accept is enabled once every item is ticked, and
// confirms with the ticks. With neither list it is a plain confirmation.
const props = defineProps({
    story: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['confirm', 'cancel']);

const criteria = computed(() => props.story.acceptance_criteria ?? []);
const checking = computed(() => criteria.value.length > 0 || props.items.length > 0);

const state = reactive({ complete: !checking.value, ticks: { criteria: [], definition_of_done: [] } });

function onKey(e) {
    if (e.key === 'Escape') {
        emit('cancel');
    }
}

onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <div class="modal-overlay" @click.self="emit('cancel')">
        <div class="modal" role="dialog" aria-modal="true" :aria-label="`Accept ${story.title}`">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('cancel')">&times;</button>
            <h3 class="modal__heading">Accept {{ story.title }}</h3>

            <template v-if="checking">
                <p class="modal__message">Check the story against its acceptance criteria and the Definition of Done.</p>
                <AcceptanceChecklist v-model:complete="state.complete" v-model:ticks="state.ticks" :criteria="criteria" :items="items" />
            </template>
            <p v-else class="modal__message">Accept {{ story.title }} as done?</p>

            <p v-if="error" class="field__error" role="alert">{{ error }}</p>

            <div class="form__actions">
                <button type="button" class="btn" @click="emit('cancel')">Not yet</button>
                <button
                    type="button"
                    class="btn btn--primary"
                    :disabled="!state.complete || busy"
                    @click="emit('confirm', state.ticks)"
                >Accept</button>
            </div>
        </div>
    </div>
</template>
