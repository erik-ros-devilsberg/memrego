<script setup>
import { computed, reactive } from 'vue';
import Pager from '../../../shared/components/Pager.vue';
import PopUp from '../../../shared/components/PopUp.vue';
import { pageOf } from '../../../shared/paging.js';
import { refusalText } from '../../../shared/refusal.js';
import StoryForm from '../../stories/components/StoryForm.vue';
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

const OPEN = ['backlog', 'shaping', 'ready', 'in_sprint'];

const storiesStore = useStoriesStore();
const submissionsStore = useSubmissionsStore();

// A new story starts from what the request says.
const draft = {
    title: props.submission.title,
    description: [props.submission.body, `(From request #${props.submission.id}.)`].filter(Boolean).join('\n\n'),
};

// The dialog's own state: the search, the page, whether a new story is being
// written and how the last save went.
const state = reactive({
    find: '',
    page: 1,
    creating: false,
    busy: false,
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
const paging = computed(() => pageOf(choices.value, state.page));

async function save(write) {
    state.busy = true;
    state.error = null;
    try {
        await write();
        emit('close');
    } catch (e) {
        state.error = refusalText(e, 'Could not save the change. Please try again.');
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

// The new story is there; attaching it is the second step. If that fails the
// story stands in the list, to pick again.
function created(story) {
    state.creating = false;
    pick(story);
}
</script>

<template>
    <PopUp :title="state.creating ? 'New story from this request' : 'Add to story'" @close="emit('close')">
        <template v-if="!state.creating">
            <input
                :value="state.find"
                class="field__input"
                type="search"
                name="q"
                placeholder="Find a story"
                aria-label="Find a story"
                @input="search($event.target.value)"
            />
            <p v-if="storiesStore.loading" class="row__meta">Loading stories…</p>
            <ul class="rows modal__list">
                <li v-for="story in paging.rows" :key="story.id">
                    <button type="button" class="row row--link" :data-story="story.slug" :disabled="state.busy" @click="pick(story)">
                        <span class="row__main">
                            <span class="row__title">{{ story.title }}</span>
                            <span class="row__meta"><span class="row__slug">{{ story.slug }}</span> · {{ story.status.replace('_', ' ') }}</span>
                        </span>
                    </button>
                </li>
                <li>
                    <button type="button" class="row row--link row--add" data-action="create" @click="state.creating = true">
                        <span class="row__title">Create a new story</span>
                    </button>
                </li>
            </ul>
            <Pager v-if="paging.lastPage > 1" :paging="paging" @turn="state.page = $event">Page {{ paging.page }} of {{ paging.lastPage }}</Pager>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions form__actions--split">
                <button v-if="submission.user_story" type="button" class="btn" :disabled="state.busy" data-action="remove-from-story" @click="remove">
                    Remove from story
                </button>
                <div class="form__actions__right">
                    <button type="button" class="btn" data-action="cancel" @click="emit('close')">Cancel</button>
                </div>
            </div>
        </template>

        <StoryForm v-else :draft="draft" save-label="Create and add" cancel-label="Back" @saved="created" @cancel="state.creating = false" />
    </PopUp>
</template>
