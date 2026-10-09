<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { useStoriesStore } from '../stores/stories.js';
import { DEFAULT_STORY_STATUS, STORY_STATUS_FILTERS, storyPill } from '../storyStatus.js';
import IconButton from './IconButton.vue';
import StoryForm from './StoryForm.vue';
import StorySummary from './StorySummary.vue';
import { closesFold } from '../fold.js';

// The Stories page's list: one filtered page from the API, a toolbar (status,
// search and New story), and the pager. A row folds the
// story out in place (StorySummary). The page owns the filters and the open
// story (both in the URL); this component emits changes, which story to open
// (null folds the open one closed) and a created story.
const props = defineProps({
    slug: { type: String, required: true },
    // { status, q, page }
    filters: { type: Object, required: true },
    // The open story's slug.
    selected: { type: String, default: null },
});

const emit = defineEmits(['update:filters', 'update:page', 'created', 'select']);

function toggle(storySlug) {
    emit('select', storySlug === props.selected ? null : storySlug);
}

// A click on the open item's body (not on a control in it) folds it closed.
function closeOnBody(event) {
    if (closesFold(event)) emit('select', null);
}

const PER_PAGE = 10;

const storiesStore = useStoriesStore();
const page = storiesStore.for(props.slug).page;

const current = computed(() => ({
    status: props.filters.status || DEFAULT_STORY_STATUS,
    q: props.filters.q ?? '',
}));
const narrowed = computed(() => current.value.status !== DEFAULT_STORY_STATUS || current.value.q);

// `all` is the UI's word for "no status filter".
function load() {
    const { status, q } = current.value;
    return storiesStore.loadPage(props.slug, {
        status: status === 'all' ? '' : status, q, page: props.filters.page || 1, per_page: PER_PAGE,
    });
}
load();
watch(() => props.filters, load, { deep: true });

let searchTimer = null;
function setFilter(key, value) {
    clearTimeout(searchTimer);
    emit('update:filters', { ...current.value, [key]: value });
}

function resetFilters() {
    clearTimeout(searchTimer);
    emit('update:filters', { status: DEFAULT_STORY_STATUS, q: '' });
}

// Search fires 300 ms after typing stops, or at once with the search button.
const search = ref(current.value.q);
watch(() => current.value.q, (q) => { search.value = q; });
function onSearch(value) {
    search.value = value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => setFilter('q', value), 300);
}
onUnmounted(() => clearTimeout(searchTimer));

// "1–10 of 23"; Previous / Next only where there is somewhere to go.
const range = computed(() => {
    const p = page.paging;
    if (!p || p.total === 0) {
        return '';
    }
    const first = (p.currentPage - 1) * p.perPage + 1;
    return `${first}–${Math.min(first + p.perPage - 1, p.total)} of ${p.total}`;
});

const count = (n, word) => (n ? `${n} ${word}${n === 1 ? '' : 's'}` : '');

function meta(story) {
    return [
        story.slug,
        story.up_votes ? `▲ ${story.up_votes}` : '',
        count(story.comment_count, 'comment'),
        count(story.request_count, 'request'),
    ].filter(Boolean).join(' · ');
}

const showForm = ref(false);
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
                class="field__input field__input--compact submission-filters__search"
                type="search"
                placeholder="Search stories"
                aria-label="Search stories"
                :value="search"
                @input="onSearch($event.target.value)"
                @keydown.enter.prevent="setFilter('q', search)"
            />
            <IconButton icon="search" label="Search" @click="setFilter('q', search)" />
            <!-- Writing a story: a + at the top, right of the filters. -->
            <IconButton v-if="page.canCreate" icon="add" label="New story" class="page-bar__end" @click="showForm = true" />
        </div>

        <p v-if="page.loading" class="row__meta">Loading stories…</p>
        <p v-else-if="page.error" class="row__meta">Could not load stories.</p>
        <p v-else-if="page.items.length === 0 && narrowed" class="row__meta">
            No stories match.
            <button type="button" class="btn" @click="resetFilters">Reset filters</button>
        </p>
        <p v-else-if="page.items.length === 0 && !page.canCreate" class="row__meta">No user stories yet.</p>

        <ul v-if="!page.loading && !page.error" class="rows">
            <li v-for="story in page.items" :key="story.id" :class="['fold', { 'fold--open': story.slug === selected }]">
                <button
                    type="button"
                    class="row row--stack row--link"
                    :aria-expanded="story.slug === selected ? 'true' : 'false'"
                    data-story
                    @click="toggle(story.slug)"
                >
                    <span class="submission-row__head">
                        <span class="row__title">{{ story.title }}</span>
                        <span class="badge submission-row__type">{{ storyPill(story.status) }}</span>
                    </span>
                    <span class="row__meta">{{ meta(story) }}</span>
                </button>
                <div v-if="story.slug === selected" class="fold__body" @click="closeOnBody">
                    <StorySummary :slug="slug" :story="story" />
                </div>
            </li>
        </ul>

        <div v-if="range" class="list-foot">
            <span class="row__meta">{{ range }}</span>
            <div class="page-bar">
                <IconButton
                    v-if="page.paging.currentPage > 1"
                    icon="previous"
                    label="Previous page"
                    @click="emit('update:page', page.paging.currentPage - 1)"
                />
                <IconButton
                    v-if="page.paging.currentPage < page.paging.lastPage"
                    icon="next"
                    label="Next page"
                    @click="emit('update:page', page.paging.currentPage + 1)"
                />
            </div>
        </div>

        <StoryForm v-if="showForm" :slug="slug" @created="emit('created', $event)" @close="showForm = false" />
    </div>
</template>
