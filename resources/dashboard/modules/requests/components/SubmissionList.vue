<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { timeAgo } from '../../../shared/dates.js';
import { DEFAULT_REQUEST_STATUS, REQUEST_STATUS_FILTERS, requestPill } from '../submissionStatus.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import IconButton from '../../../shared/components/IconButton.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import SubmissionDetail from './SubmissionDetail.vue';
import SubmissionForm from './SubmissionForm.vue';
import { closesFold } from '../../../shared/fold.js';

// The requests list. On the requests page it gets the URL's filters and page,
// shows the toolbar and the pager, and folds the open request out under its
// row (SubmissionDetail); a click emits which request to open, or null to fold
// the open one closed. On the project board it gets no filters and each row
// links to that request on the requests page.
const props = defineProps({
    slug: { type: String, required: true },
    // { status, type, q, page } on the requests page; undefined on the board.
    filters: { type: Object, default: undefined },
    selectedId: { type: Number, default: null },
    // The open request when a deep link names one that is not on this page.
    linked: { type: Object, default: null },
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

// All of the project's requests load once; status, type, search and paging
// happen here in the browser, so changing them never asks the server.
// `silent` is the live refresh.
// A request changed by someone else (live.js) is tinted until its row is clicked.
const live = useLiveEventsStore();

function load({ silent = false } = {}) {
    return submissionsStore.load(props.slug, { silent });
}
load();

// `all` is the UI's word for "no status filter"; `active` is new and promoted
// (as the API's filter reads it). Search looks in the title and the body.
const ACTIVE = ['new', 'promoted'];
const filtered = computed(() => {
    const { status, type, q } = current.value;
    const needle = q.trim().toLowerCase();
    return bucket.items.filter((s) => (status === 'all' || (status === 'active' ? ACTIVE.includes(s.status) : s.status === status))
        && (!type || s.type === type)
        && (!needle || `${s.title} ${s.body ?? ''}`.toLowerCase().includes(needle)));
});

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
const paging = computed(() => {
    if (!onPage.value) return null;
    const total = filtered.value.length;
    const lastPage = Math.max(1, Math.ceil(total / PER_PAGE));
    const currentPage = Math.min(Math.max(1, Number(props.filters.page) || 1), lastPage);
    return { currentPage, lastPage, perPage: PER_PAGE, total };
});
const pageItems = computed(() => {
    if (!onPage.value) return bucket.items;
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

// The open request's header drops its age: the folded-out detail shows the date.
function meta(s) {
    const open = onPage.value && s.id === props.selectedId;
    return [s.user_story?.title, open ? null : timeAgo(s.created_at)].filter(Boolean).join(' · ');
}

const showForm = ref(false);

// Bulk delete (a product owner clearing a batch): pick rows, then confirm.
const selecting = ref(false);
const chosen = ref(new Set());
const confirmingDelete = ref(false);
const deleteError = ref(null);

function startSelecting() {
    chosen.value = new Set();
    deleteError.value = null;
    selecting.value = true;
}

function stopSelecting() {
    selecting.value = false;
    chosen.value = new Set();
}

function choose(id, on) {
    const next = new Set(chosen.value);
    on ? next.add(id) : next.delete(id);
    chosen.value = next;
}

async function deleteChosen() {
    confirmingDelete.value = false;
    try {
        await submissionsStore.removeMany(props.slug, [...chosen.value]);
        stopSelecting();
    } catch {
        deleteError.value = 'Could not delete the requests. Please try again.';
    }
}

function filed(submission) {
    emit('select', submission.id);
}

// The page's requests, with a deep-linked open one on top when it is not among them.
const shown = computed(() => {
    const extra = props.linked && !pageItems.value.some((s) => s.id === props.linked.id) ? [props.linked] : [];
    return [...extra, ...pageItems.value];
});

function toggle(id) {
    emit('select', id === props.selectedId ? null : id);
}

// A click on the open item's body (not on a control in it) folds it closed.
function closeOnBody(event) {
    if (closesFold(event)) emit('select', null);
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
                class="field__input field__input--compact page-bar__fill"
                type="search"
                placeholder="Search requests"
                aria-label="Search requests"
                :value="search"
                @input="onSearch($event.target.value)"
                @keydown.enter.prevent="setFilter('q', search)"
            />
            <IconButton icon="search" label="Search" @click="setFilter('q', search)" />
            <!-- Filing a request: a + at the top, right of the filters. -->
            <IconButton v-if="bucket.canCreate" icon="add" label="New request" class="page-bar__end" @click="showForm = true" />
            <IconButton v-if="bucket.canDelete && !selecting" icon="delete" label="Select requests to delete" @click="startSelecting" />
        </div>

        <p v-if="bucket.loading" class="row__meta">Loading requests…</p>
        <p v-else-if="bucket.error" class="field__error">
            Could not load requests.
        </p>
        <p v-else-if="filtered.length === 0 && onPage && narrowed" class="row__meta">
            No requests match.
            <button type="button" class="btn" @click="resetFilters">Reset filters</button>
        </p>
        <p v-else-if="bucket.items.length === 0 && !bucket.canCreate" class="row__meta">
            No requests yet.
        </p>

        <div v-if="selecting" class="page-bar">
            <button type="button" class="btn" @click="stopSelecting">Cancel</button>
            <button type="button" class="btn btn--danger" :disabled="!chosen.size" @click="confirmingDelete = true">Delete {{ chosen.size }}</button>
        </div>
        <ConfirmDialog
            v-if="confirmingDelete"
            title="Delete requests"
            :message="`Delete ${chosen.size} request${chosen.size === 1 ? '' : 's'}? This cannot be undone.`"
            confirm-label="Delete"
            @confirm="deleteChosen"
            @cancel="confirmingDelete = false"
        />
        <p v-if="deleteError" class="field__error" role="alert">{{ deleteError }}</p>

        <ul v-if="!bucket.loading && !bucket.error" class="rows">
            <li v-for="s in shown" :key="s.id" :class="['fold', { 'fold--open': onPage && !selecting && s.id === selectedId }]">
                <!-- Selecting for bulk delete: each row is a checkbox instead. -->
                <label v-if="selecting" class="row row--stack" data-request>
                    <span class="row__head">
                        <input type="checkbox" :checked="chosen.has(s.id)" :aria-label="`Select ${s.title}`" @change="choose(s.id, $event.target.checked)" />
                        <span class="row__title">{{ s.title }}</span>
                    </span>
                    <span class="row__meta">{{ meta(s) }}</span>
                </label>
                <button
                    v-else-if="onPage"
                    type="button"
                    class="row row--stack row--link"
                    :class="{ 'row--changed': live.isChanged(slug, `request:${s.id}`) }"
                    :aria-expanded="s.id === selectedId ? 'true' : 'false'"
                    data-request
                    @click="live.seen(slug, `request:${s.id}`); toggle(s.id)"
                >
                    <span class="row__head">
                        <span class="row__title">{{ s.title }}</span>
                        <span :class="['badge', `badge--${s.type}`]">{{ requestPill(s) }}</span>
                    </span>
                    <span class="row__meta">{{ meta(s) }}</span>
                </button>
                <router-link
                    v-else
                    class="row row--stack row--link"
                    :to="{ path: `/projects/${slug}/requests`, query: { request: s.id } }"
                    data-request
                >
                    <span class="row__head">
                        <span class="row__title">{{ s.title }}</span>
                        <span :class="['badge', `badge--${s.type}`]">{{ requestPill(s) }}</span>
                    </span>
                    <span class="row__meta">{{ meta(s) }}</span>
                </router-link>
                <div v-if="onPage && !selecting && s.id === selectedId" class="fold__body" @click="closeOnBody">
                    <SubmissionDetail :key="s.id" :slug="slug" :submission="s" />
                </div>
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
