<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SubmissionList from '../components/SubmissionList.vue';
import { DEFAULT_REQUEST_STATUS } from '../submissionStatus.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';

// The Requests menu page: one centred list whose open request folds out in
// place. Everything a view depends on lives in the URL query, so a filtered
// page with a request open can be reloaded and shared: status (left out when it
// is the default, Active), type, q, page, and the open request's id.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();
const submissionsStore = useSubmissionsStore();
const bucket = submissionsStore.for(props.slug);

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

// A deep link may name a request that is not on the current page (or not in
// the current filter): fetch it on its own so the list can still show it open.
// Opening a request, from a link or its row, counts as interacting with it.
const linked = ref(null);
const live = useLiveEventsStore();
watch(requestedId, async (id) => {
    linked.value = null;
    if (id) live.seen(props.slug, `request:${id}`);
    if (id && !bucket.items.some((s) => s.id === id)) {
        try {
            linked.value = await submissionsStore.fetchOne(props.slug, id);
        } catch {
            linked.value = null;
        }
    }
}, { immediate: true });

// The deep-linked request, only while it is the open one.
const linkedOpen = computed(() => (linked.value?.id === requestedId.value ? linked.value : null));
</script>

<template>
    <div data-section="submissions" class="list-page">
        <section class="card">
            <SubmissionList
                :slug="slug"
                :filters="filters"
                :selected-id="requestedId"
                :linked="linkedOpen"
                @update:filters="setFilters"
                @update:page="setPage"
                @select="select"
            />
        </section>
    </div>
</template>
