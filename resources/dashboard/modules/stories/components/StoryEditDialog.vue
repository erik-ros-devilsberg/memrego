<script setup>
import { reactive, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useStoriesStore } from '../stores/stories.js';

// Edit a story's text: title, description and acceptance criteria, with room
// to write. The story page's pen opens it; a save emits the fresh story.
const props = defineProps({
    slug: { type: String, required: true },
    story: { type: Object, required: true },
});

const emit = defineEmits(['saved', 'close']);

const storiesStore = useStoriesStore();

const form = reactive({
    title: props.story.title ?? '',
    description: props.story.description ?? '',
    acceptance_criteria: props.story.acceptance_criteria ?? '',
});
const errors = ref({});
const formError = ref(null);
const busy = ref(false);

async function save() {
    busy.value = true;
    errors.value = {};
    formError.value = null;
    try {
        emit('saved', await storiesStore.update(props.slug, props.story.slug, { ...form }));
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            errors.value = e.body.errors;
        } else {
            formError.value = 'Could not save the story. Please try again.';
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Edit story">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Edit story</h3>

            <form class="form" @submit.prevent="save">
                <p v-if="formError" class="field__error" role="alert">{{ formError }}</p>
                <label class="field">
                    <span class="field__label">Title</span>
                    <input v-model="form.title" class="field__input" name="title" />
                    <span v-if="errors.title" class="field__error">{{ errors.title[0] }}</span>
                </label>
                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea v-model="form.description" class="field__input" name="description" rows="6"></textarea>
                    <span v-if="errors.description" class="field__error">{{ errors.description[0] }}</span>
                </label>
                <label class="field">
                    <span class="field__label">Acceptance criteria</span>
                    <textarea
                        v-model="form.acceptance_criteria"
                        class="field__input"
                        name="acceptance_criteria"
                        rows="7"
                        placeholder="- One testable criterion per line"
                    ></textarea>
                    <span v-if="errors.acceptance_criteria" class="field__error">{{ errors.acceptance_criteria[0] }}</span>
                </label>
                <div class="form__actions">
                    <button type="button" class="btn" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="busy">Save</button>
                </div>
            </form>
        </div>
    </div>
</template>
