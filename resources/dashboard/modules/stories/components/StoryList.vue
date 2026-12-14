<script setup>
import { computed, onUnmounted, reactive, watch } from 'vue';
import { useStoriesStore } from '../stores/stories.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { ACTIVE_STORY_STATUSES, DEFAULT_STORY_STATUS, STORY_STATUS_FILTERS, storyPill } from '../storyStatus.js';
import IconButton from '../../../shared/components/IconButton.vue';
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

const PER_PAGE = 10;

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

let searchTimer = null;
function setFilter(key, value) {
    clearTimeout(searchTimer);
    emit('update:filters', { ...current.value, [key]: value });
}

function resetFilters() {
    clearTimeout(searchTimer);
    emit('update:filters', { status: DEFAULT_STORY_STATUS, q: '' });
}

// The list's own state: the search being typed (it fires 300 ms after typing
// stops, or at once with the search button).
const state = reactive({ search: current.value.q });
watch(() => current.value.q, (q) => { state.search = q; });
function onSearch(value) {
    state.search = value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => setFilter('q', value), 300);
}
onUnmounted(() => clearTimeout(searchTimer));

// "1–10 of 23"; Previous / Next only where there is somewhere to go.
const paging = computed(() => {
    const total = filtered.value.length;
    const lastPage = Math.max(1, Math.ceil(total / PER_PAGE));
    const currentPage = Math.min(Math.max(1, Number(props.filters.page) || 1), lastPage);
    return { currentPage, lastPage, perPage: PER_PAGE, total };
});
const pageItems = computed(() => {
    const start = (paging.value.currentPage - 1) * PER_PAGE;
    return filtered.value.slice(start, start + PER_PAGE);
});
const range = computed(() => {
    const p = paging.value;
    if (!p || p.total === 0) {
        return '';
    }
    const first = (p.currentPage - 1) * p.perPage + 1;
    return `${first}–${Math.min(first + p.perPage - 1, p.total)} of ${p.total}`;
});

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
</script>

<template>
    <div class="story-list">
        <div class="page-bar">
            <select
                class="field__select field__select--compact"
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
                aria-label="Search stories"
                :value="state.search"
                @input="onSearch($event.target.value)"
                @keydown.enter.prevent="setFilter('q', state.search)"
            />
            <IconButton icon="search" label="Search" @click="setFilter('q', state.search)" />
            <!-- Writing a story: a + at the top, right of the filters. -->
            <IconButton v-if="storiesStore.canCreate" icon="add" label="New story" class="page-bar__end" @click="storiesStore.show('new')" />
        </div>

        <p v-if="storiesStore.loading" class="row__meta">Loading stories…</p>
        <p v-else-if="storiesStore.error" class="row__meta">Could not load stories.</p>
        <p v-else-if="filtered.length === 0 && narrowed" class="row__meta">
            No stories match.
            <button type="button" class="btn" @click="resetFilters">Reset filters</button>
        </p>
        <p v-else-if="storiesStore.items.length === 0 && !storiesStore.canCreate" class="row__meta">No user stories yet.</p>

        <ul v-if="!storiesStore.loading && !storiesStore.error" class="rows">
            <li v-for="story in pageItems" :key="story.id">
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

        <div v-if="range" class="list-foot">
            <span class="row__meta">{{ range }}</span>
            <div class="page-bar">
                <IconButton
                    v-if="paging.currentPage > 1"
                    icon="previous"
                    label="Previous page"
                    @click="emit('update:page', paging.currentPage - 1)"
                />
                <IconButton
                    v-if="paging.currentPage < paging.lastPage"
                    icon="next"
                    label="Next page"
                    @click="emit('update:page', paging.currentPage + 1)"
                />
            </div>
        </div>

        <StoryForm v-if="storiesStore.dialog === 'new'" @created="emit('created', $event)" />
    </div>
</template>
