<script setup>
import { computed } from 'vue';
import { useStoriesStore } from '../stores/stories.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { ACTIVE_STORY_STATUSES, DEFAULT_STORY_STATUS, STORY_STATUS_FILTERS, storyPill } from '../storyStatus.js';
import IconButton from '../../../shared/components/IconButton.vue';
import Pager from '../../../shared/components/Pager.vue';
import PopUp from '../../../shared/components/PopUp.vue';
import { pageOf } from '../../../shared/paging.js';
import { useSearch } from '../../../shared/search.js';
import StoryForm from './StoryForm.vue';

// The Stories page's list: the project's stories, a toolbar (status, search
// and New story) and the pager. Each row links to its story page; nothing
// folds out. The page owns the filters (in the URL); this component emits
// filter and page changes and a created story.
const props = defineProps({
    slug: { type: String, required: true },
    // { status, q, page }
    filters: { type: Object, required: true },
});

const emit = defineEmits(['update:filters', 'update:page', 'created']);

const storiesStore = useStoriesStore();
// A story changed by someone else (live.js) is tinted until its row is clicked.
const live = useLiveEventsStore();

const current = computed(() => ({
    status: props.filters.status || DEFAULT_STORY_STATUS,
    q: props.filters.q ?? '',
}));
const narrowed = computed(() => current.value.status !== DEFAULT_STORY_STATUS || current.value.q);

// The project's stories are the stories store's, loaded when the project was
// selected; status, search and paging happen here in the browser, so changing
// them never asks the server. `all` is the UI's word for "no status filter";
// `active` is backlog, shaping, ready and in sprint, as the API reads it. Search looks
// in the title, the slug and the description.

const filtered = computed(() => {
    const { status, q } = current.value;
    const needle = q.trim().toLowerCase();
    return storiesStore.items
        .filter((s) => (status === 'all' || (status === 'active' ? ACTIVE_STORY_STATUSES.includes(s.status) : s.status === status))
            && (!needle || `${s.title} ${s.slug} ${s.description ?? ''}`.toLowerCase().includes(needle)));
});

function setFilter(key, value) {
    stop();
    emit('update:filters', { ...current.value, [key]: value });
}

const { search, type, now, stop } = useSearch(() => current.value.q, (q) => setFilter('q', q));

function resetFilters() {
    stop();
    emit('update:filters', { status: DEFAULT_STORY_STATUS, q: '' });
}

const paging = computed(() => pageOf(filtered.value, props.filters.page));

const count = (n, word) => (n ? `${n} ${word}${n === 1 ? '' : 's'}` : '');

// A story's requests are counted from the requests store, so a link or a
// change shows here at once.
const submissionsStore = useSubmissionsStore();

// The slug leads the line under the title, as on a sprint card.
function meta(story) {
    return [
        story.slug,
        count(story.comment_count, 'comment'),
        count(submissionsStore.forStory(story.id).length, 'request'),
    ].filter(Boolean).join(' · ');
}

// Opening a story marks it seen and hands the story page this list (filtered,
// searched and ordered, every page) so it can go on to the next.
function opened(story) {
    live.seen(props.slug, `story:${story.slug}`);
    storiesStore.follow(props.slug, filtered.value.map((s) => s.slug), story.slug);
}

function created(story) {
    storiesStore.show(null);
    emit('created', story);
}
</script>

<template>
    <div class="story-list">
        <div class="page-bar">
            <select
                class="field__select field__select--compact"
                name="status"
                aria-label="Filter by status"
                :value="current.status"
                @change="setFilter('status', $event.target.value)"
            >
                <option v-for="option in STORY_STATUS_FILTERS" :key="option.value" :value="option.value">
                    {{ option.label }}
                </option>
            </select>
            <input
                class="field__input field__input--compact page-bar__fill"
                type="search"
                placeholder="Search stories"
                name="q"
                aria-label="Search stories"
                :value="search.typed"
                @input="type($event.target.value)"
                @keydown.enter.prevent="now"
            />
            <IconButton icon="search" label="Search" data-action="search" @click="now" />
            <!-- Writing a story: a + at the top, right of the filters. -->
            <IconButton v-if="storiesStore.canCreate" icon="add" label="New story" class="page-bar__end" data-action="new-story" @click="storiesStore.show('new')" />
        </div>

        <p v-if="storiesStore.loading" class="row__meta">Loading stories…</p>
        <p v-else-if="storiesStore.error" class="row__meta">Could not load stories.</p>
        <p v-else-if="filtered.length === 0 && narrowed" class="row__meta">
            No stories match.
            <button type="button" class="btn" data-action="reset-filters" @click="resetFilters">Reset filters</button>
        </p>
        <p v-else-if="storiesStore.items.length === 0 && !storiesStore.canCreate" class="row__meta">No user stories yet.</p>

        <ul v-if="!storiesStore.loading && !storiesStore.error" class="rows">
            <li v-for="story in paging.rows" :key="story.id">
                <router-link
                    :to="`/projects/${slug}/stories/${story.slug}`"
                    :class="['row', 'row--stack', 'row--link', { 'row--changed': live.isChanged(slug, `story:${story.slug}`) }]"
                    data-story
                    @click="opened(story)"
                >
                    <span class="row__head">
                        <span class="row__title">{{ story.title }}</span>
                        <span class="badge">{{ storyPill(story.status) }}</span>
                    </span>
                    <span class="row__meta"><span class="row__status">{{ storyPill(story.status) }}</span><span class="row__slug">{{ story.slug }}</span>{{ meta(story).slice(story.slug.length) }}</span>
                </router-link>
            </li>
        </ul>

        <Pager v-if="paging.range" :paging="paging" @turn="emit('update:page', $event)" />

        <PopUp v-if="storiesStore.dialog === 'new'" title="New story" @close="storiesStore.show(null)">
            <StoryForm save-label="Create story" @saved="created" @cancel="storiesStore.show(null)" />
        </PopUp>
    </div>
</template>
