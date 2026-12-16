<script setup>
// An ordered list of short texts, edited in place: the Definition of Done and a
// story's acceptance criteria. The list is the caller's (`v-model`); every
// change emits a new array. Empty items stay while editing: the caller drops
// them when it saves.
const props = defineProps({
    modelValue: { type: Array, required: true },
    legend: { type: String, required: true },
    // The inputs' name, for forms and tests.
    name: { type: String, required: true },
});

const emit = defineEmits(['update:modelValue']);

function edit(index, value) {
    emit('update:modelValue', props.modelValue.map((item, i) => (i === index ? value : item)));
}

function add() {
    emit('update:modelValue', [...props.modelValue, '']);
}

function remove(index) {
    emit('update:modelValue', props.modelValue.filter((_, i) => i !== index));
}
</script>

<template>
    <fieldset class="checklist">
        <legend class="field__label">{{ legend }}</legend>
        <div v-for="(item, index) in modelValue" :key="index" class="checklist__item">
            <input
                :value="item"
                type="text"
                :name="name"
                class="checklist__text field__input"
                :aria-label="`Item ${index + 1}`"
                @input="edit(index, $event.target.value)"
            />
            <button type="button" class="btn btn--danger" data-action="remove" @click="remove(index)">Remove</button>
        </div>
        <button type="button" class="btn checklist__add" data-action="add-item" @click="add">Add item</button>
    </fieldset>
</template>
