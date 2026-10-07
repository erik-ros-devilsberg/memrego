<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { useStoriesStore } from '../stores/stories.js';
import { DEFAULT_STORY_STATUS, STORY_STATUS_FILTERS, storyPill } from '../storyStatus.js';
import IconButton from './IconButton.vue';
import StoryForm from './StoryForm.vue';

// The Stories page's list: one filtered page from the API, a toolbar (status
// and search), the pager, and "New story" as the last card. The page owns the
// filters (in the URL); this component emits changes and a created story.
const props = defineProps({
    slug: { type: String, required: true },
    // { status, q, page }
    filters: { type: Object, required: true },
});

const emit = defineEmits(['update:filters', 'update:page', 'created']);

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
        </div>

        <p v-if="page.loading" class="row__meta">Loading stories…</p>
        <p v-else-if="page.error" class="row__meta">Could not load stories.</p>
        <p v-else-if="page.items.length === 0 && narrowed" class="row__meta">
            No stories match.
            <button type="button" class="btn" @click="resetFilters">Reset filters</button>
        </p>
        <p v-else-if="page.items.length === 0 && !page.canCreate" class="row__meta">No user stories yet.</p>

        <ul v-if="!page.loading && !page.error" class="rows">
            <li v-for="story in page.items" :key="story.id">
                <router-link class="row row--stack row--link" :to="`/projects/${slug}/stories/${story.slug}`">
                    <span class="submission-row__head">
                        <span class="row__title">{{ story.title }}</span>
                        <span class="badge submission-row__type">{{ storyPill(story.status) }}</span>
                    </span>
                    <span class="row__meta">{{ meta(story) }}</span>
                </router-link>
            </li>
            <!-- Writing a story is always the last card of the list. -->
            <li v-if="page.canCreate">
                <button type="button" class="row row--link row--add" @click="showForm = true">
                    <span class="row__main">
                        <span class="row__title">New story</span>
                        <span class="row__meta">Write it here, or start one from a request</span>
                    </span>
                </button>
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
