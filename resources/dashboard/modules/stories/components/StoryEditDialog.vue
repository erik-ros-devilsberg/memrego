<script setup>
import { reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useStoriesStore } from '../stores/stories.js';

// Edit a story's text: title, description and acceptance criteria, with room
// to write. The story page's pen opens it (the stories store's `edit` dialog);
// a save applies the story through the store and closes the dialog.
const props = defineProps({
    story: { type: Object, required: true },
});

const storiesStore = useStoriesStore();

// The dialog's draft: the text being edited and how the last save went.
const state = reactive({
    form: {
        title: props.story.title ?? '',
        description: props.story.description ?? '',
        acceptance_criteria: props.story.acceptance_criteria ?? '',
    },
    errors: {},
    error: null,
    busy: false,
});

async function save() {
    state.busy = true;
    state.errors = {};
    state.error = null;
    try {
        await storiesStore.update(props.story.slug, { ...state.form });
        storiesStore.show(null);
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            state.errors = e.body.errors;
        } else {
            state.error = 'Could not save the story. Please try again.';
        }
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="storiesStore.show(null)">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Edit story">
            <button type="button" class="modal__close" aria-label="Close" @click="storiesStore.show(null)">&times;</button>
            <h3 class="modal__heading">Edit story</h3>

            <form class="form" @submit.prevent="save">
                <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                <label class="field">
                    <span class="field__label">Title</span>
                    <input v-model="state.form.title" class="field__input" name="title" />
                    <span v-if="state.errors.title" class="field__error">{{ state.errors.title[0] }}</span>
                </label>
                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea v-model="state.form.description" class="field__input" name="description" rows="6"></textarea>
                    <span v-if="state.errors.description" class="field__error">{{ state.errors.description[0] }}</span>
                </label>
                <label class="field">
                    <span class="field__label">Acceptance criteria</span>
                    <textarea
                        v-model="state.form.acceptance_criteria"
                        class="field__input"
                        name="acceptance_criteria"
                        rows="7"
                        placeholder="- One testable criterion per line"
                    ></textarea>
                    <span v-if="state.errors.acceptance_criteria" class="field__error">{{ state.errors.acceptance_criteria[0] }}</span>
                </label>
                <div class="form__actions">
                    <button type="button" class="btn" @click="storiesStore.show(null)">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="state.busy">Save</button>
                </div>
            </form>
        </div>
    </div>
</template>
