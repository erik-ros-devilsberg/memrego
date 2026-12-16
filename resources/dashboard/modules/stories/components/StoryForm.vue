<script setup>
import { computed, reactive, watch } from 'vue';
import ListEditor from '../../../shared/components/ListEditor.vue';
import { refusedFields } from '../../../shared/refusal.js';
import { criteriaError, keptItems, slugify } from '../../../shared/text.js';
import { useStoriesStore } from '../stores/stories.js';

// The one story form: it writes a new story (from the stories list, or
// prefilled with a `draft` from a request), which starts in the backlog, or
// edits the text of one (`story`). The stories store applies what is saved;
// the caller closes its pop-up. A slug is chosen once: a new story has the
// field, following the title until it is edited by hand; a draft takes its
// slug from the title, and an edit leaves it alone.
const props = defineProps({
    story: { type: Object, default: null },
    draft: { type: Object, default: null },
    saveLabel: { type: String, default: 'Save' },
    cancelLabel: { type: String, default: 'Cancel' },
});

const emit = defineEmits(['saved', 'cancel']);

const storiesStore = useStoriesStore();
const choosesSlug = !props.story && !props.draft;
const start = props.story ?? props.draft ?? {};

// What is typed and how the last save went.
const state = reactive({
    form: {
        title: start.title ?? '',
        description: start.description ?? '',
        acceptance_criteria: [...(start.acceptance_criteria ?? [])],
    },
    slug: slugify(start.title ?? ''),
    slugTouched: false,
    errors: {}, // field -> [messages]
    error: null,
    busy: false,
});

watch(() => state.form.title, (title) => {
    if (!state.slugTouched) {
        state.slug = slugify(title);
    }
});

const titleError = computed(() => (state.errors.title ?? (choosesSlug ? null : state.errors.slug))?.[0]);
const criteriaFailure = computed(() => criteriaError(state.errors));

async function save() {
    state.busy = true;
    state.errors = {};
    state.error = null;
    const body = { ...state.form, acceptance_criteria: keptItems(state.form.acceptance_criteria) };
    try {
        emit('saved', await (props.story
            ? storiesStore.update(props.story.slug, body)
            : storiesStore.create({ ...body, slug: state.slug, status: 'backlog' })));
    } catch (e) {
        state.errors = refusedFields(e) ?? {};
        state.error = refusedFields(e) ? null : 'Could not save the story. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <form class="form" @submit.prevent="save">
        <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        <label class="field">
            <span class="field__label">Title</span>
            <input v-model="state.form.title" class="field__input" name="title" required />
            <span v-if="titleError" class="field__error" role="alert">{{ titleError }}</span>
        </label>
        <label v-if="choosesSlug" class="field">
            <span class="field__label">Slug</span>
            <input v-model="state.slug" class="field__input" name="slug" required @input="state.slugTouched = true" />
            <span v-if="state.errors.slug" class="field__error" role="alert">{{ state.errors.slug[0] }}</span>
        </label>
        <label class="field">
            <span class="field__label">Description</span>
            <textarea v-model="state.form.description" class="field__input" name="description" rows="6"></textarea>
            <span v-if="state.errors.description" class="field__error" role="alert">{{ state.errors.description[0] }}</span>
        </label>
        <div class="field">
            <ListEditor v-model="state.form.acceptance_criteria" legend="Acceptance criteria" name="criterion" />
            <span v-if="criteriaFailure" class="field__error" role="alert">{{ criteriaFailure }}</span>
        </div>
        <div class="form__actions">
            <button type="button" class="btn" data-action="cancel" @click="emit('cancel')">{{ cancelLabel }}</button>
            <button type="submit" class="btn btn--primary" :disabled="state.busy" data-action="save">{{ saveLabel }}</button>
        </div>
    </form>
</template>
