<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { timeAgo } from '../dates.js';
import { DEFAULT_REQUEST_STATUS, REQUEST_STATUS_FILTERS, requestPill } from '../submissionStatus.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import IconButton from './IconButton.vue';
import SubmissionForm from './SubmissionForm.vue';

// The requests list. On the requests page it is the left column of a list |
// detail layout: it gets the URL's filters and page, shows the toolbar and the
// pager, and emits which request to show on the right. On the project board it
// gets no filters and each row links to that request on the requests page.
const props = defineProps({
    slug: { type: String, required: true },
    // { status, type, q, page } on the requests page; undefined on the board.
    filters: { type: Object, default: undefined },
    selectedId: { type: Number, default: null },
});

const emit = defineEmits(['update:filters', 'update:page', 'select']);

const PER_PAGE = 10;

// The slug is fixed for the component's life (the project layout remounts per
// project), so one reactive bucket drives the list.
const submissionsStore = useSubmissionsStore();
const bucket = submissionsStore.for(props.slug);

const onPage = computed(() => props.filters !== undefined);
const current = computed(() => ({
    status: props.filters?.status || DEFAULT_REQUEST_STATUS,
    type: props.filters?.type ?? '',
    q: props.filters?.q ?? '',
}));
const narrowed = computed(() => current.value.status !== DEFAULT_REQUEST_STATUS || current.value.type || current.value.q);

// `all` is the UI's word for "no status filter".
function load() {
    if (!onPage.value) {
        return submissionsStore.load(props.slug);
    }
    const { status, type, q } = current.value;
    return submissionsStore.load(props.slug, {
        filters: { status: status === 'all' ? '' : status, type, q, page: props.filters.page || 1, per_page: PER_PAGE },
    });
}
load();
watch(() => props.filters, load, { deep: true });

function setFilter(key, value) {
    clearTimeout(searchTimer);
    emit('update:filters', { ...current.value, [key]: value });
}

function resetFilters() {
    clearTimeout(searchTimer);
    emit('update:filters', { status: DEFAULT_REQUEST_STATUS, type: '', q: '' });
}

// Search fires 300 ms after typing stops, or at once with the search button.
const search = ref(current.value.q);
watch(() => current.value.q, (q) => { search.value = q; });
let searchTimer = null;
function onSearch(value) {
    search.value = value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => setFilter('q', value), 300);
}
onUnmounted(() => clearTimeout(searchTimer));

// "1–10 of 23"; Previous / Next only where there is somewhere to go.
const paging = computed(() => bucket.paging);
const range = computed(() => {
    const p = paging.value;
    if (!p || p.total === 0) {
        return '';
    }
    const first = (p.currentPage - 1) * p.perPage + 1;
    return `${first}–${Math.min(first + p.perPage - 1, p.total)} of ${p.total}`;
});

function meta(s) {
    return [s.user_story?.title, timeAgo(s.created_at)].filter(Boolean).join(' · ');
}

const showForm = ref(false);

function filed(submission) {
    emit('select', submission.id);
}
</script>

<template>
    <div class="submission-list">
        <div v-if="onPage" class="page-bar">
            <select
                class="field__select field__select--compact"
                aria-label="Filter by status"
                :value="current.status"
                @change="setFilter('status', $event.target.value)"
            >
                <option v-for="option in REQUEST_STATUS_FILTERS" :key="option.value" :value="option.value">
                    {{ option.label }}
                </option>
            </select>
            <select
                class="field__select field__select--compact"
                aria-label="Filter by type"
                :value="current.type"
                @change="setFilter('type', $event.target.value)"
            >
                <option value="">All types</option>
                <option value="bug">Bug</option>
                <option value="feature">Feature</option>
            </select>
            <input
                class="field__input field__input--compact submission-filters__search"
                type="search"
                placeholder="Search requests"
                aria-label="Search requests"
                :value="search"
                @input="onSearch($event.target.value)"
                @keydown.enter.prevent="setFilter('q', search)"
            />
            <IconButton icon="search" label="Search" @click="setFilter('q', search)" />
        </div>

        <p v-if="bucket.loading" class="submission-list__status">Loading requests…</p>
        <p v-else-if="bucket.error" class="submission-list__status submission-list__status--error">
            Could not load requests.
        </p>
        <p v-else-if="bucket.items.length === 0 && onPage && narrowed" class="submission-list__empty">
            No requests match.
            <button type="button" class="btn" @click="resetFilters">Reset filters</button>
        </p>
        <p v-else-if="bucket.items.length === 0 && !bucket.canCreate" class="submission-list__empty">
            No requests yet.
        </p>

        <ul v-if="!bucket.loading && !bucket.error" class="rows">
            <li v-for="s in bucket.items" :key="s.id">
                <button
                    v-if="onPage"
                    type="button"
                    :class="['row', 'row--stack', 'row--link', { 'row--selected': s.id === selectedId }]"
                    :aria-current="s.id === selectedId ? 'true' : undefined"
                    data-request
                    @click="emit('select', s.id)"
                >
                    <span class="submission-row__head">
                        <span class="row__title">{{ s.title }}</span>
                        <span :class="['badge', `badge--${s.type}`, 'submission-row__type']">{{ requestPill(s) }}</span>
                    </span>
                    <span class="row__meta">{{ meta(s) }}</span>
                </button>
                <router-link
                    v-else
                    class="row row--stack row--link"
                    :to="{ path: `/projects/${slug}/requests`, query: { request: s.id } }"
                    data-request
                >
                    <span class="submission-row__head">
                        <span class="row__title">{{ s.title }}</span>
                        <span :class="['badge', `badge--${s.type}`, 'submission-row__type']">{{ requestPill(s) }}</span>
                    </span>
                    <span class="row__meta">{{ meta(s) }}</span>
                </router-link>
            </li>
            <!-- Filing a request is always the last card of the list. -->
            <li v-if="bucket.canCreate">
                <button type="button" class="row row--link row--add" @click="showForm = true">
                    <span class="row__main">
                        <span class="row__title">New request</span>
                        <span class="row__meta">A bug or a feature you want</span>
                    </span>
                </button>
            </li>
        </ul>

        <div v-if="onPage && range" class="list-foot">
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

        <!-- The form writes through the store, so the list updates reactively;
             a new request is then shown on the right. -->
        <SubmissionForm v-if="showForm" :slug="slug" @saved="filed" @close="showForm = false" />
    </div>
</template>
