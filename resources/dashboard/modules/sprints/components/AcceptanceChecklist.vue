<script setup>
import { computed, reactive, watch } from 'vue';

// The product owner's check of a finished story: its acceptance criteria,
// then the project's Definition of Done, as checkboxes. `complete` (v-model)
// is true once every box is ticked, and at once when both lists are empty.
// The ticks are not stored; they are the moment of checking. One checklist
// for the accept dialog and the sign-off dialog.
const props = defineProps({
    criteria: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
});

const emit = defineEmits(['update:complete']);

const state = reactive({
    criteria: props.criteria.map(() => false),
    done: props.items.map(() => false),
});
const complete = computed(() => [...state.criteria, ...state.done].every(Boolean));

watch(complete, (value) => emit('update:complete', value), { immediate: true });
</script>

<template>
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
