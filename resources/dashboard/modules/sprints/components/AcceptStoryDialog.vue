<script setup>
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue';

// The product owner's acceptance of a finished story, checked against its own
// acceptance criteria and then the project's Definition of Done: every item of
// both must be ticked before Accept is enabled. The ticks are not stored; they
// are the moment of checking. With neither list it is a plain confirmation.
const props = defineProps({
    story: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const emit = defineEmits(['confirm', 'cancel']);

const criteria = computed(() => props.story.acceptance_criteria ?? []);

// The ticks, one per criterion and one per Definition of Done item.
const state = reactive({
    criteria: criteria.value.map(() => false),
    done: props.items.map(() => false),
});
const complete = computed(() => [...state.criteria, ...state.done].every(Boolean));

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

            <template v-if="criteria.length || items.length">
                <p class="modal__message">Check the story against its acceptance criteria and the Definition of Done.</p>
                <fieldset v-if="criteria.length" class="checklist">
                    <legend class="field__label">Acceptance criteria</legend>
                    <label v-for="(item, index) in criteria" :key="index" class="checklist__item">
                        <input v-model="state.criteria[index]" type="checkbox" />
                        <span>{{ item }}</span>
                    </label>
                </fieldset>
                <fieldset v-if="items.length" class="checklist">
                    <legend class="field__label">Definition of Done</legend>
                    <label v-for="(item, index) in items" :key="index" class="checklist__item">
                        <input v-model="state.done[index]" type="checkbox" />
                        <span>{{ item }}</span>
                    </label>
                </fieldset>
            </template>
            <p v-else class="modal__message">Accept {{ story.title }} as done?</p>

            <p v-if="error" class="field__error" role="alert">{{ error }}</p>

            <div class="form__actions">
                <button type="button" class="btn" @click="emit('cancel')">Not yet</button>
                <button
                    type="button"
                    class="btn btn--primary"
                    :disabled="!complete || busy"
                    @click="emit('confirm')"
                >Accept</button>
            </div>
        </div>
    </div>
</template>
