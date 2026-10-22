<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { ApiError } from '../../../shared/api.js';
import IconButton from '../../../shared/components/IconButton.vue';
import { slugify } from '../../../shared/text.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { useSubmissionsStore } from '../stores/submissions.js';

// "Add to story": attach the request to the story that covers it (which
// promotes it), start a new story from the request, or remove the story it has.
// One modal for all three; it closes once the change is saved. The stories load
// once and page here, ten at a time, so the dialog stays within the screen.
const props = defineProps({
    slug: { type: String, required: true },
    submission: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const OPEN = ['backlog', 'shaping', 'in_sprint'];
const PER_PAGE = 10;

const storiesStore = useStoriesStore();
const submissionsStore = useSubmissionsStore();
const stories = storiesStore.for(props.slug);
storiesStore.load(props.slug);

const find = ref('');
const choices = computed(() => {
    const needle = find.value.trim().toLowerCase();
    return stories.items
        .filter((story) => OPEN.includes(story.status))
        .filter((story) => !needle || story.title.toLowerCase().includes(needle));
});

// A search covers every story and starts again on page 1.
const page = ref(1);
const lastPage = computed(() => Math.max(1, Math.ceil(choices.value.length / PER_PAGE)));
const shown = computed(() => choices.value.slice((page.value - 1) * PER_PAGE, page.value * PER_PAGE));
watch(find, () => { page.value = 1; });

const creating = ref(false);
const draft = reactive({
    title: props.submission.title,
    description: [props.submission.body, `(From request #${props.submission.id}.)`].filter(Boolean).join('\n\n'),
    acceptance_criteria: '',
});

const busy = ref(false);
const errors = ref({});
const error = ref(null);

async function save(write) {
    busy.value = true;
    errors.value = {};
    error.value = null;
    try {
        await write();
        emit('close');
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            errors.value = e.body.errors;
        } else {
            error.value = 'Could not save the change. Please try again.';
        }
    } finally {
        busy.value = false;
    }
}

function pick(story) {
    save(() => submissionsStore.attachStory(props.slug, props.submission.id, story.id));
}

function remove() {
    save(() => submissionsStore.detachStory(props.slug, props.submission.id));
}

function createAndAdd() {
    save(async () => {
        const story = await storiesStore.create(props.slug, {
            title: draft.title,
            slug: slugify(draft.title),
            description: draft.description,
            acceptance_criteria: draft.acceptance_criteria,
            status: 'backlog',
        });
        await submissionsStore.attachStory(props.slug, props.submission.id, story.id);
    });
}

const firstError = computed(() => Object.values(errors.value)[0]?.[0] ?? error.value);
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" :aria-label="creating ? 'New story from this request' : 'Add to story'">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>

            <template v-if="!creating">
                <h3 class="modal__heading">Add to story</h3>
                <input
                    v-model="find"
                    class="field__input"
                    type="search"
                    placeholder="Find a story"
                    aria-label="Find a story"
                />
                <p v-if="stories.loading" class="row__meta">Loading stories…</p>
                <ul class="rows modal__list">
                    <li v-for="story in shown" :key="story.id">
                        <button type="button" class="row row--link" :disabled="busy" @click="pick(story)">
                            <span class="row__main">
                                <span class="row__title">{{ story.title }}</span>
                                <span class="row__meta">{{ story.status.replace('_', ' ') }}</span>
                            </span>
                        </button>
                    </li>
                    <li>
                        <button type="button" class="row row--link row--add" @click="creating = true">
                            <span class="row__title">Create a new story</span>
                        </button>
                    </li>
                </ul>
                <div v-if="lastPage > 1" class="list-foot">
                    <span class="row__meta">Page {{ page }} of {{ lastPage }}</span>
                    <div class="page-bar">
                        <IconButton v-if="page > 1" icon="previous" label="Previous page" @click="page -= 1" />
                        <IconButton v-if="page < lastPage" icon="next" label="Next page" @click="page += 1" />
                    </div>
                </div>
                <p v-if="firstError" class="field__error" role="alert">{{ firstError }}</p>
                <div class="form__actions form__actions--split">
                    <button v-if="submission.user_story" type="button" class="btn" :disabled="busy" @click="remove">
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
                    <input v-model="draft.title" class="field__input" name="title" required />
                </label>
                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea v-model="draft.description" class="field__input" name="description" rows="5"></textarea>
                </label>
                <label class="field">
                    <span class="field__label">Acceptance criteria</span>
                    <textarea
                        v-model="draft.acceptance_criteria"
                        class="field__input"
                        name="acceptance_criteria"
                        rows="4"
                        placeholder="- One testable criterion per line"
                    ></textarea>
                </label>
                <p v-if="firstError" class="field__error" role="alert">{{ firstError }}</p>
                <div class="form__actions">
                    <button type="button" class="btn" @click="creating = false">Back</button>
                    <button type="button" class="btn btn--primary" :disabled="busy" @click="createAndAdd">Create and add</button>
                </div>
            </form>
        </div>
    </div>
</template>
