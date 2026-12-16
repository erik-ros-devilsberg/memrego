<script setup>
import { computed, reactive, watch } from 'vue';

// The product owner's check of a finished story: its acceptance criteria,
// then the project's Definition of Done, as checkboxes. `complete` (v-model)
// is true once every box is ticked, and at once when both lists are empty.
// `ticks` (v-model) is which boxes are ticked, `{ criteria, definition_of_done }`
// by position, sent with the accept for the server to record. One checklist
// for the accept dialog and the sign-off dialog. With more than one box, Tick all
// (at the end of the last list) ticks every box of both lists; each can still be unticked.
const props = defineProps({
    criteria: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:complete', 'update:ticks']);

const state = reactive({
    criteria: props.criteria.map(() => false),
    done: props.items.map(() => false),
});
const complete = computed(() => [...state.criteria, ...state.done].every(Boolean));
const canTickAll = computed(() => props.criteria.length + props.items.length > 1);

function tickAll() {
    state.criteria = state.criteria.map(() => true);
    state.done = state.done.map(() => true);
}

watch(complete, (value) => emit('update:complete', value), { immediate: true });
watch(
    () => ({ criteria: [...state.criteria], definition_of_done: [...state.done] }),
    (ticks) => emit('update:ticks', ticks),
    { immediate: true },
);
</script>

<template>
    <fieldset v-if="criteria.length" class="checklist">
        <legend class="field__label">Acceptance criteria</legend>
        <label v-for="(item, index) in criteria" :key="index" class="checklist__item">
            <input v-model="state.criteria[index]" type="checkbox" />
            <span>{{ item }}</span>
        </label>
        <button v-if="canTickAll && !items.length" type="button" class="btn btn--label checklist__add" :disabled="complete" data-action="tick-all" @click="tickAll">Tick all</button>
    </fieldset>
    <fieldset v-if="items.length" class="checklist">
        <legend class="field__label">Definition of Done</legend>
        <label v-for="(item, index) in items" :key="index" class="checklist__item">
            <input v-model="state.done[index]" type="checkbox" />
            <span>{{ item }}</span>
        </label>
        <button v-if="canTickAll" type="button" class="btn btn--label checklist__add" :disabled="complete" data-action="tick-all" @click="tickAll">Tick all</button>
    </fieldset>
</template>
