<script setup>
import { computed, onUnmounted } from 'vue';
import { timeAgo } from '../../../shared/dates.js';
import { ACTIVE_REQUEST_STATUSES, DEFAULT_REQUEST_STATUS, REQUEST_STATUS_FILTERS, requestNumber, requestPill } from '../submissionStatus.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import IconButton from '../../../shared/components/IconButton.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import SubmissionDetail from './SubmissionDetail.vue';
import SubmissionForm from './SubmissionForm.vue';
import SubmissionVote from './SubmissionVote.vue';
import { closesFold } from '../../../shared/fold.js';

// The requests list: the URL's filters and page, the toolbar and the pager.
// The open request (the store's `openId`) folds out under its row
// (SubmissionDetail); a click emits which request to open, or null to fold
// the open one closed. Status, type, search and paging happen here in the
// browser over the store's requests, so changing them never asks the server.
const props = defineProps({
    slug: { type: String, required: true },
    filters: { type: Object, required: true }, // { status, type, q, page }
});

const emit = defineEmits(['update:filters', 'update:page', 'select']);

const PER_PAGE = 10;

const submissionsStore = useSubmissionsStore();
// A request changed by someone else (live.js) is tinted until its row is clicked.
const live = useLiveEventsStore();

const current = computed(() => ({
    status: props.filters.status || DEFAULT_REQUEST_STATUS,
    type: props.filters.type ?? '',
    q: props.filters.q ?? '',
}));
const narrowed = computed(() => current.value.status !== DEFAULT_REQUEST_STATUS || current.value.type || current.value.q);

// `all` is the UI's word for "no status filter"; `active` is new and promoted
// (as the API's filter reads it). Search looks in the title and the body.
const filtered = computed(() => {
    const { status, type, q } = current.value;
    const needle = q.trim().toLowerCase();
    return submissionsStore.items.filter((s) => (status === 'all' || (status === 'active' ? ACTIVE_REQUEST_STATUSES.includes(s.status) : s.status === status))
        && (!type || s.type === type)
        && (!needle || `${s.title} ${s.body ?? ''}`.toLowerCase().includes(needle)));
});

function setFilter(key, value) {
    clearTimeout(searchTimer);
    if (key === 'q') typed = value;
    emit('update:filters', { ...current.value, [key]: value });
}

function resetFilters() {
    clearTimeout(searchTimer);
    typed = '';
    emit('update:filters', { status: DEFAULT_REQUEST_STATUS, type: '', q: '' });
}

// Search fires 300 ms after typing stops, or at once with Enter or the search
// button. The box shows the URL's `q`; what is typed meanwhile stays in the box.
let typed = current.value.q;
let searchTimer = null;
function onSearch(value) {
    typed = value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => setFilter('q', value), 300);
}
onUnmounted(() => clearTimeout(searchTimer));

// "1–10 of 23"; Previous / Next only where there is somewhere to go.
const paging = computed(() => {
    const total = filtered.value.length;
    const lastPage = Math.max(1, Math.ceil(total / PER_PAGE));
    const currentPage = Math.min(Math.max(1, Number(props.filters.page) || 1), lastPage);
    return { currentPage, lastPage, total };
});
const pageItems = computed(() => {
    const start = (paging.value.currentPage - 1) * PER_PAGE;
    return filtered.value.slice(start, start + PER_PAGE);
});
const range = computed(() => {
    const { currentPage, total } = paging.value;
    if (total === 0) return '';
    const first = (currentPage - 1) * PER_PAGE + 1;
    return `${first}–${Math.min(first + PER_PAGE - 1, total)} of ${total}`;
});

const isOpen = (s) => !submissionsStore.selecting && s.id === submissionsStore.openId;

const count = (n, word) => (n ? `${n} ${word}${n === 1 ? '' : 's'}` : '');

// The story and the comments, then the age. The open request's
// header drops its age: the folded-out detail shows the date.
function meta(s) {
    return [
        s.user_story?.title,
        count(s.comment_count, 'comment'),
        isOpen(s) ? null : timeAgo(s.created_at),
    ].filter(Boolean).join(' · ');
}

function toggle(id) {
    live.seen(props.slug, `request:${id}`);
    emit('select', id === submissionsStore.openId ? null : id);
}

// A click on the open item's body (not on a control in it) folds it closed.
function closeOnBody(event) {
    if (closesFold(event)) emit('select', null);
}
</script>

<template>
    <div class="submission-list">
        <div class="page-bar">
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
                :value="current.q"
                @input="onSearch($event.target.value)"
                @keydown.enter.prevent="setFilter('q', $event.target.value)"
            />
            <IconButton icon="search" label="Search" @click="setFilter('q', typed)" />
            <!-- Filing a request: a + at the top, right of the filters. -->
            <IconButton v-if="submissionsStore.canCreate" icon="add" label="New request" class="page-bar__end" @click="submissionsStore.show('new')" />
            <IconButton v-if="submissionsStore.canDelete && !submissionsStore.selecting" icon="delete" label="Select requests to delete" @click="submissionsStore.startSelecting()" />
        </div>

        <p v-if="submissionsStore.loading" class="row__meta">Loading requests…</p>
        <p v-else-if="submissionsStore.error" class="field__error">
            Could not load requests.
        </p>
        <p v-else-if="filtered.length === 0 && narrowed" class="row__meta">
            No requests match.
            <button type="button" class="btn" @click="resetFilters">Reset filters</button>
        </p>
        <p v-else-if="submissionsStore.items.length === 0 && !submissionsStore.canCreate" class="row__meta">
            No requests yet.
        </p>

        <div v-if="submissionsStore.selecting" class="page-bar">
            <button type="button" class="btn" @click="submissionsStore.stopSelecting()">Cancel</button>
            <button type="button" class="btn btn--danger" :disabled="!submissionsStore.chosen.length" @click="submissionsStore.show('delete')">Delete {{ submissionsStore.chosen.length }}</button>
        </div>
        <ConfirmDialog
            v-if="submissionsStore.dialog === 'delete'"
            title="Delete requests"
            :message="`Delete ${submissionsStore.chosen.length} request${submissionsStore.chosen.length === 1 ? '' : 's'}? This cannot be undone.`"
            confirm-label="Delete"
            @confirm="submissionsStore.deleteChosen()"
            @cancel="submissionsStore.show(null)"
        />
        <p v-if="submissionsStore.selecting && submissionsStore.failure" class="field__error" role="alert">{{ submissionsStore.failure }}</p>

        <ul v-if="!submissionsStore.loading && !submissionsStore.error" class="rows">
            <li v-for="s in pageItems" :key="s.id" :class="['fold', { 'fold--open': isOpen(s) }]">
                <!-- Selecting for bulk delete: each row is a checkbox instead. -->
                <label v-if="submissionsStore.selecting" class="row row--stack" data-request>
                    <span class="row__head">
                        <input type="checkbox" :checked="submissionsStore.chosen.includes(s.id)" :aria-label="`Select ${s.title}`" @change="submissionsStore.choose(s.id, $event.target.checked)" />
                        <span class="row__title">{{ s.title }}</span>
                    </span>
                    <span class="row__meta"><span class="row__slug">{{ requestNumber(s) }}</span><template v-if="meta(s)"> · {{ meta(s) }}</template></span>
                </label>
                <div v-else class="row row--split row--link" :class="{ 'row--changed': live.isChanged(slug, `request:${s.id}`) }">
                    <button
                        type="button"
                        class="row__open"
                        :aria-expanded="isOpen(s) ? 'true' : 'false'"
                        data-request
                        @click="toggle(s.id)"
                    >
                        <span class="row__head">
                            <span class="row__title">{{ s.title }}</span>
                        </span>
                        <span class="row__meta"><span class="row__slug">{{ requestNumber(s) }}</span><template v-if="meta(s)"> · {{ meta(s) }}</template></span>
                    </button>
                    <!-- The pill on the title's line, the votes on the second. -->
                    <div class="row__end">
                        <span :class="['badge', `badge--${s.type}`]">{{ requestPill(s) }}</span>
                        <SubmissionVote :submission="s" />
                    </div>
                </div>
                <div v-if="isOpen(s)" class="fold__body" @click="closeOnBody">
                    <SubmissionDetail :key="s.id" :slug="slug" :submission="s" />
                </div>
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

        <!-- A filed request opens. -->
        <SubmissionForm v-if="submissionsStore.dialog === 'new'" :slug="slug" @saved="emit('select', $event.id)" @close="submissionsStore.show(null)" />
    </div>
</template>
