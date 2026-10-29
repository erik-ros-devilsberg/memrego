<script setup>
import { computed, reactive, watch } from 'vue';
import { ApiError } from '../../../shared/api.js';
import ListEditor from '../../../shared/components/ListEditor.vue';
import { useStoriesStore } from '../stores/stories.js';
import { criteriaError, keptItems, slugify } from '../../../shared/text.js';

// Write a new story (the stories list's `new` dialog). It starts in the
// backlog; the stories store applies it, the list shows it, and the created
// story is emitted so the page can open it.
const emit = defineEmits(['created']);

const storiesStore = useStoriesStore();

// The dialog's draft: the story being written and how the last save went.
const state = reactive({
    form: {
        title: '',
        slug: '',
        description: '',
        acceptance_criteria: [],
        status: 'backlog',
    },
    slugTouched: false,
    errors: {}, // field -> [messages]
    error: null,
    busy: false,
});

// Keep the slug in sync with the title until the user edits the slug by hand.
watch(() => state.form.title, (title) => {
    if (!state.slugTouched) {
        state.form.slug = slugify(title);
    }
});

const criteriaFailure = computed(() => criteriaError(state.errors));

async function submit() {
    state.busy = true;
    state.errors = {};
    state.error = null;
    try {
        const created = await storiesStore.create({ ...state.form, acceptance_criteria: keptItems(state.form.acceptance_criteria) });
        storiesStore.show(null);
        emit('created', created);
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
        <div class="modal" role="dialog" aria-modal="true" aria-label="New story">
            <button type="button" class="modal__close" aria-label="Close" @click="storiesStore.show(null)">&times;</button>
            <h3 class="modal__heading">New story</h3>

            <form class="form" @submit.prevent="submit">
                <p v-if="state.error" class="field__error">{{ state.error }}</p>

                <label class="field">
                    <span class="field__label">Title</span>
                    <input class="field__input" name="title" v-model="state.form.title" required />
                    <span v-if="state.errors.title" class="field__error">{{ state.errors.title[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Slug</span>
                    <input class="field__input" name="slug" v-model="state.form.slug" @input="state.slugTouched = true" required />
                    <span v-if="state.errors.slug" class="field__error">{{ state.errors.slug[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea class="field__input" name="description" v-model="state.form.description" rows="6"></textarea>
                    <span v-if="state.errors.description" class="field__error">{{ state.errors.description[0] }}</span>
                </label>

                <div class="field">
                    <ListEditor v-model="state.form.acceptance_criteria" legend="Acceptance criteria" name="criterion" />
                    <span v-if="criteriaFailure" class="field__error">{{ criteriaFailure }}</span>
                </div>

                <div class="form__actions">
                    <button type="button" class="btn" @click="storiesStore.show(null)">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="state.busy">Create story</button>
                </div>
            </form>
        </div>
    </div>
</template>
