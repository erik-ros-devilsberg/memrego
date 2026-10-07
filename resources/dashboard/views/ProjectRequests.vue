<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SubmissionDetail from '../components/SubmissionDetail.vue';
import SubmissionList from '../components/SubmissionList.vue';
import { DEFAULT_REQUEST_STATUS } from '../submissionStatus.js';
import { useSubmissionsStore } from '../stores/submissions.js';

// The Requests menu page: the list on the left, the selected request on the
// right. Everything a view depends on lives in the URL query, so a filtered
// page with a request open can be reloaded and shared: status (left out when it
// is the default, Active), type, q, page, and the selected request's id.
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

function select(id) {
    writeQuery({ ...route.query, request: String(id) });
}

// A deep link may name a request that is not on the current page (or not in
// the current filter): fetch it on its own so the right column still shows it.
const linked = ref(null);
watch(requestedId, async (id) => {
    linked.value = null;
    if (id && !bucket.items.some((s) => s.id === id)) {
        try {
            linked.value = await submissionsStore.fetchOne(props.slug, id);
        } catch {
            linked.value = null;
        }
    }
}, { immediate: true });

// The request on the right: the one in the URL, or else the first on the page.
const selected = computed(() => {
    const id = requestedId.value;
    if (id) {
        return bucket.items.find((s) => s.id === id) ?? (linked.value?.id === id ? linked.value : null);
    }
    return bucket.items[0] ?? null;
});
</script>

<template>
    <div data-section="submissions" class="columns columns--half">
        <section class="card">
            <SubmissionList
                :slug="slug"
                :filters="filters"
                :selected-id="selected?.id ?? null"
                @update:filters="setFilters"
                @update:page="setPage"
                @select="select"
            />
        </section>

        <div class="sticky">
            <SubmissionDetail v-if="selected" :key="selected.id" :slug="slug" :submission="selected" />
            <p v-else-if="!bucket.loading" class="card row__meta">Select a request to read it here.</p>
        </div>
    </div>
</template>
