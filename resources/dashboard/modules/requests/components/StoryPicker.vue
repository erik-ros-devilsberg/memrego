<script setup>
import { computed, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import IconButton from '../../../shared/components/IconButton.vue';
import { slugify } from '../../../shared/text.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { useSubmissionsStore } from '../stores/submissions.js';

// "Add to story": attach the request to the story that covers it (which
// promotes it), start a new story from the request, or remove the story it has.
// One modal for all three; it closes once the change is saved. The stories are
// the stories store's (loaded with the project) and page here, ten at a time,
// so the dialog stays within the screen.
const props = defineProps({
    slug: { type: String, required: true },
    submission: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const OPEN = ['backlog', 'shaping', 'in_sprint'];
const PER_PAGE = 10;

const storiesStore = useStoriesStore();
const submissionsStore = useSubmissionsStore();

// The dialog's draft: the search, the page, the new story being written and
// how the last save went.
const state = reactive({
    find: '',
    page: 1,
    creating: false,
    draft: {
        title: props.submission.title,
        description: [props.submission.body, `(From request #${props.submission.id}.)`].filter(Boolean).join('\n\n'),
        acceptance_criteria: '',
    },
    busy: false,
    errors: {},
    error: null,
});

const choices = computed(() => {
    const needle = state.find.trim().toLowerCase();
    return storiesStore.items
        .filter((story) => OPEN.includes(story.status))
        .filter((story) => !needle || story.title.toLowerCase().includes(needle));
});

// A search covers every story and starts again on page 1.
function search(value) {
    state.find = value;
    state.page = 1;
}
const lastPage = computed(() => Math.max(1, Math.ceil(choices.value.length / PER_PAGE)));
const shown = computed(() => choices.value.slice((state.page - 1) * PER_PAGE, state.page * PER_PAGE));

async function save(write) {
    state.busy = true;
    state.errors = {};
    state.error = null;
    try {
        await write();
        emit('close');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            state.errors = e.body.errors;
        } else {
            state.error = 'Could not save the change. Please try again.';
        }
    } finally {
        state.busy = false;
    }
}

function pick(story) {
    save(() => submissionsStore.attachStory(props.submission.id, story.id));
}

function remove() {
    save(() => submissionsStore.detachStory(props.submission.id));
}

function createAndAdd() {
    const { draft } = state;
    save(async () => {
        const story = await storiesStore.create({
            title: draft.title,
            slug: slugify(draft.title),
            description: draft.description,
            acceptance_criteria: draft.acceptance_criteria,
            status: 'backlog',
        });
        await submissionsStore.attachStory(props.submission.id, story.id);
    });
}

const firstError = computed(() => Object.values(state.errors)[0]?.[0] ?? state.error);
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" :aria-label="state.creating ? 'New story from this request' : 'Add to story'">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>

            <template v-if="!state.creating">
                <h3 class="modal__heading">Add to story</h3>
                <input
                    :value="state.find"
                    class="field__input"
                    type="search"
                    placeholder="Find a story"
                    aria-label="Find a story"
                    @input="search($event.target.value)"
                />
                <p v-if="storiesStore.loading" class="row__meta">Loading stories…</p>
                <ul class="rows modal__list">
                    <li v-for="story in shown" :key="story.id">
                        <button type="button" class="row row--link" :disabled="state.busy" @click="pick(story)">
                            <span class="row__main">
                                <span class="row__title">{{ story.title }}</span>
                                <span class="row__meta"><span class="row__slug">{{ story.slug }}</span> · {{ story.status.replace('_', ' ') }}</span>
                            </span>
                        </button>
                    </li>
                    <li>
                        <button type="button" class="row row--link row--add" @click="state.creating = true">
                            <span class="row__title">Create a new story</span>
                        </button>
                    </li>
                </ul>
                <div v-if="lastPage > 1" class="list-foot">
                    <span class="row__meta">Page {{ state.page }} of {{ lastPage }}</span>
                    <div class="page-bar">
                        <IconButton v-if="state.page > 1" icon="previous" label="Previous page" @click="state.page -= 1" />
                        <IconButton v-if="state.page < lastPage" icon="next" label="Next page" @click="state.page += 1" />
                    </div>
                </div>
                <p v-if="firstError" class="field__error" role="alert">{{ firstError }}</p>
                <div class="form__actions form__actions--split">
                    <button v-if="submission.user_story" type="button" class="btn" :disabled="state.busy" @click="remove">
                        Remove from story
                    </button>
                    <div class="form__actions__right">
                        <button type="button" class="btn" @click="emit('close')">Cancel</button>
                    </div>
                </div>
            </template>

            <form v-else class="form" @submit.prevent="createAndAdd">
                <h3 class="modal__heading">New story from this request</h3>
                <label class="field">
                    <span class="field__label">Title</span>
                    <input v-model="state.draft.title" class="field__input" name="title" required />
                </label>
                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea v-model="state.draft.description" class="field__input" name="description" rows="5"></textarea>
                </label>
                <label class="field">
                    <span class="field__label">Acceptance criteria</span>
                    <textarea
                        v-model="state.draft.acceptance_criteria"
                        class="field__input"
                        name="acceptance_criteria"
                        rows="4"
                        placeholder="- One testable criterion per line"
                    ></textarea>
                </label>
                <p v-if="firstError" class="field__error" role="alert">{{ firstError }}</p>
                <div class="form__actions">
                    <button type="button" class="btn" @click="state.creating = false">Back</button>
                    <button type="button" class="btn btn--primary" :disabled="state.busy" @click="createAndAdd">Create and add</button>
                </div>
            </form>
        </div>
    </div>
</template>
