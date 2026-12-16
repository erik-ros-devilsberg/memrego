<script setup>
import { reactive } from 'vue';
import { refusedFields } from '../../../shared/refusal.js';
import { useRoadmapsStore } from '../stores/roadmaps.js';
import PopUp from '../../../shared/components/PopUp.vue';

// A new roadmap (no `roadmap`) or an edit of one: its name and description.
const props = defineProps({
    roadmap: { type: Object, default: null },
});

const emit = defineEmits(['saved', 'close']);

const store = useRoadmapsStore();

// The draft, copied once when the dialog opens.
const state = reactive({
    form: { name: props.roadmap?.name ?? '', description: props.roadmap?.description ?? '' },
    busy: false,
    errors: {},
    error: null,
});

async function save() {
    state.busy = true;
    state.errors = {};
    state.error = null;
    const body = { name: state.form.name.trim(), description: state.form.description.trim() || null };
    try {
        const saved = props.roadmap ? await store.update(props.roadmap.id, body) : await store.create(body);
        emit('saved', saved);
        emit('close');
    } catch (e) {
        state.errors = refusedFields(e) ?? {};
        state.error = refusedFields(e) ? null : 'Could not save the roadmap. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <PopUp :title="roadmap ? 'Edit roadmap' : 'New roadmap'" @close="emit('close')">
        <form class="form" @submit.prevent="save">
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <label class="field">
                <span class="field__label">Name</span>
                <input v-model="state.form.name" class="field__input" name="name" maxlength="255" required />
                <span v-if="state.errors.name" class="field__error">{{ state.errors.name[0] }}</span>
            </label>
            <label class="field">
                <span class="field__label">Description</span>
                <textarea v-model="state.form.description" class="field__input" name="description" rows="5" placeholder="The scenario: where it leads and why"></textarea>
                <span v-if="state.errors.description" class="field__error">{{ state.errors.description[0] }}</span>
            </label>
            <div class="form__actions">
                <button type="button" class="btn" data-action="cancel" @click="emit('close')">Cancel</button>
                <button type="submit" class="btn btn--primary" :disabled="state.busy || !state.form.name.trim()" data-action="save">Save</button>
            </div>
        </form>
    </PopUp>
</template>
