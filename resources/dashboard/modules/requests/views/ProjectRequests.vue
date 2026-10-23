<script setup>
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SubmissionList from '../components/SubmissionList.vue';
import { DEFAULT_REQUEST_STATUS } from '../submissionStatus.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { useSubmissionsStore } from '../stores/submissions.js';

// The Requests menu page: one centred list whose open request folds out in
// place. Everything a view depends on lives in the URL query, so a filtered
// page with a request open can be reloaded and shared: status (left out when it
// is the default, Active), type, q, page, and the open request's id.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();

const text = (value) => (typeof value === 'string' ? value : '');

const filters = computed(() => ({
    status: text(route.query.status) || DEFAULT_REQUEST_STATUS,
    type: text(route.query.type),
    q: text(route.query.q),
    page: Math.max(1, Number.parseInt(text(route.query.page), 10) || 1),
}));
const requestedId = computed(() => Number.parseInt(text(route.query.request), 10) || null);

// Rewrite the query; empty values and the default status are left out.
function writeQuery(next) {
    const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '' && value != null));
    if (query.status === DEFAULT_REQUEST_STATUS) {
        delete query.status;
    }
    router.replace({ query });
}

// A filter change starts again on page 1 and keeps the open request.
function setFilters({ status, type, q }) {
    writeQuery({ status, type, q, request: route.query.request });
}

function setPage(page) {
    writeQuery({ ...route.query, page: page > 1 ? String(page) : '' });
}

// Open a request, or fold the open one closed (null).
function select(id) {
    writeQuery({ ...route.query, request: id == null ? '' : String(id) });
}

// The URL's open request is the store's `openId`, which the list folds out:
// one path for a row click (through `select`) and a link from elsewhere.
// Opening a request counts as interacting with it.
const submissionsStore = useSubmissionsStore();
const live = useLiveEventsStore();
watch(requestedId, (id) => {
    submissionsStore.open(id);
    if (id) live.seen(props.slug, `request:${id}`);
}, { immediate: true });
</script>

<template>
    <div data-section="submissions" class="list-page">
        <section class="card">
            <SubmissionList
                :slug="slug"
                :filters="filters"
                @update:filters="setFilters"
                @update:page="setPage"
                @select="select"
            />
        </section>
    </div>
</template>
