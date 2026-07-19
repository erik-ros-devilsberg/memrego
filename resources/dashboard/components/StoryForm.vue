<script setup>
import { reactive, ref, watch } from 'vue';
import { ApiError } from '../api.js';
import { useStoriesStore } from '../stores/stories.js';
import { slugify } from '../text.js';
import { STATUSES, STATUS_LABELS } from '../storyStatus.js';

const props = defineProps({
    slug: { type: String, required: true },
});

const emit = defineEmits(['created', 'close']);

const storiesStore = useStoriesStore();

const form = reactive({
    title: '',
    slug: '',
    description: '',
    acceptance_criteria: '',
    status: 'backlog',
});

const errors = ref({}); // field -> [messages]
const formError = ref(null);
const submitting = ref(false);
const slugTouched = ref(false);

// Keep the slug in sync with the title until the user edits the slug by hand.
watch(() => form.title, (title) => {
    if (!slugTouched.value) {
        form.slug = slugify(title);
    }
});

function onSlugInput() {
    slugTouched.value = true;
}

async function submit() {
    submitting.value = true;
    errors.value = {};
    formError.value = null;
    try {
        // Create through the store so the list reflects the new story reactively.
        const created = await storiesStore.create(props.slug, {
            title: form.title,
            slug: form.slug,
            description: form.description,
            acceptance_criteria: form.acceptance_criteria,
            status: form.status,
        });
        emit('created', created);
        emit('close');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            errors.value = e.body.errors;
        } else {
            formError.value = 'Could not save the story. Please try again.';
        }
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="New story">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">New story</h3>

            <form class="form" @submit.prevent="submit">
                <p v-if="formError" class="field__error">{{ formError }}</p>

                <label class="field">
                    <span class="field__label">Title</span>
                    <input class="field__input" name="title" v-model="form.title" required />
                    <span v-if="errors.title" class="field__error">{{ errors.title[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Slug</span>
                    <input class="field__input" name="slug" v-model="form.slug" @input="onSlugInput" required />
                    <span v-if="errors.slug" class="field__error">{{ errors.slug[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea class="field__input" name="description" v-model="form.description" rows="6"></textarea>
                    <span v-if="errors.description" class="field__error">{{ errors.description[0] }}</span>
                </label>
                <div class="field">
                    <span class="field__label">Preview</span>
                    <!-- Escaped by Vue's text interpolation — raw markdown is shown safely. -->
                    <div class="field__preview">{{ form.description }}</div>
                </div>

                <label class="field">
                    <span class="field__label">Acceptance criteria</span>
                    <textarea class="field__input" name="acceptance_criteria" v-model="form.acceptance_criteria" rows="4"></textarea>
                    <span v-if="errors.acceptance_criteria" class="field__error">{{ errors.acceptance_criteria[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Status</span>
                    <select class="field__select" name="status" v-model="form.status">
                        <option v-for="s in STATUSES" :key="s" :value="s">{{ STATUS_LABELS[s] }}</option>
                    </select>
                </label>

                <div class="form__actions">
                    <button type="button" class="btn" @click="emit('close')">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="submitting">Create story</button>
                </div>
            </form>
        </div>
    </div>
</template>
