<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useStoriesStore } from '../stores/stories.js';
import { useSubmissionsStore } from '../stores/submissions.js';
import SubmissionForm from './SubmissionForm.vue';

const props = defineProps({
    slug: { type: String, required: true },
    // The requests page passes its URL filters ({ status, type, q }) and gets
    // the filter controls; the project board passes none and stays unfiltered.
    filters: { type: Object, default: undefined },
});

const emit = defineEmits(['update:filters']);

// Read this project's submissions from the shared store. The slug is fixed for
// the component's life (the detail view remounts per project), so a single
// reactive bucket is enough — its fields drive the list.
const submissionsStore = useSubmissionsStore();
const bucket = submissionsStore.for(props.slug);

const showForm = ref(false);
const editing = ref(null); // the submission being edited, or null for a new one

const filterable = computed(() => props.filters !== undefined);
const current = computed(() => ({
    status: props.filters?.status ?? '',
    type: props.filters?.type ?? '',
    q: props.filters?.q ?? '',
}));
const hasFilters = computed(() => Object.values(current.value).some((v) => v));

onMounted(() => submissionsStore.load(props.slug, { filters: props.filters ?? {} }));
watch(() => props.filters, (filters) => submissionsStore.load(props.slug, { filters: filters ?? {} }), { deep: true });

function setFilter(key, value) {
    emit('update:filters', { ...current.value, [key]: value });
}

// Search fires 300 ms after typing stops; the selects fire at once.
const search = ref(current.value.q);
watch(() => current.value.q, (q) => { search.value = q; });
let searchTimer = null;
function onSearch(value) {
    search.value = value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => setFilter('q', value), 300);
}
onUnmounted(() => clearTimeout(searchTimer));

function clearFilters() {
    clearTimeout(searchTimer);
    emit('update:filters', { status: '', type: '', q: '' });
}

// Triage: the product owner (or an admin) attaches the covering story (which
// promotes the request), detaches it (back to new), or declines / reopens a
// request without a story. The project's stories are only fetched once some row
// is triageable, so other roles never pay for the picker.
const storiesStore = useStoriesStore();
const stories = storiesStore.for(props.slug);
const canTriageAny = computed(() => bucket.items.some((s) => s.can?.triage));
watch(canTriageAny, (yes) => { if (yes) storiesStore.load(props.slug); }, { immediate: true });

const triageError = ref(false);

async function triage(call) {
    triageError.value = false;
    try {
        await call();
        return true;
    } catch {
        triageError.value = true;
        return false;
    }
}

// On failure the row's data is unchanged, so Vue won't re-render the select;
// put it back to the saved value by hand.
async function setStory(submission, select) {
    const ok = await triage(() => (select.value === ''
        ? submissionsStore.detachStory(props.slug, submission.id)
        : submissionsStore.attachStory(props.slug, submission.id, Number(select.value))));
    if (!ok) {
        select.value = submission.user_story_id ?? '';
    }
}

function decline(submission) {
    triage(() => submissionsStore.decline(props.slug, submission.id));
}

function reopen(submission) {
    triage(() => submissionsStore.reopen(props.slug, submission.id));
}

function openNew() {
    editing.value = null;
    showForm.value = true;
}

function openEdit(submission) {
    editing.value = submission;
    showForm.value = true;
}

function close() {
    showForm.value = false;
    editing.value = null;
}
</script>

<template>
    <div class="submission-list">
        <div class="submission-list__header">
            <button
                v-if="bucket.canCreate"
                type="button"
                class="btn btn--primary"
                @click="openNew"
            >New request</button>
        </div>

        <div v-if="filterable" class="submission-filters">
            <select
                class="field__select field__select--compact"
                name="filter-status"
                aria-label="Filter by status"
                :value="current.status"
                @change="setFilter('status', $event.target.value)"
            >
                <option value="">All statuses</option>
                <option value="new">new</option>
                <option value="promoted">promoted</option>
                <option value="done">done</option>
                <option value="declined">declined</option>
            </select>
            <select
                class="field__select field__select--compact"
                name="filter-type"
                aria-label="Filter by type"
                :value="current.type"
                @change="setFilter('type', $event.target.value)"
            >
                <option value="">All types</option>
                <option value="bug">bug</option>
                <option value="feature">feature</option>
            </select>
            <input
                class="field__input submission-filters__search"
                type="search"
                name="filter-q"
                placeholder="Search requests"
                aria-label="Search requests"
                :value="search"
                @input="onSearch($event.target.value)"
            />
        </div>

        <p v-if="triageError" class="submission-list__status submission-list__status--error">
            Could not save the change.
        </p>

        <p v-if="bucket.loading" class="submission-list__status">Loading requests…</p>
        <p v-else-if="bucket.error" class="submission-list__status submission-list__status--error">
            Could not load requests.
        </p>
        <p v-else-if="bucket.items.length === 0 && hasFilters" class="submission-list__empty">
            No requests match.
            <button type="button" class="btn" @click="clearFilters">Clear filters</button>
        </p>
        <p v-else-if="bucket.items.length === 0" class="submission-list__empty">
            No requests yet.
        </p>

        <ul v-else class="rows">
            <li v-for="s in bucket.items" :key="s.id" class="row row--stack">
                <!-- Status leads (it is what a submitter checks for); the type
                     pill sits at the far end. -->
                <div class="submission-row__head">
                    <span class="row__status">{{ s.status }}</span>
                    <span class="row__title">{{ s.title }}</span>
                    <span :class="['badge', `badge--${s.type}`, 'submission-row__type']">{{ s.type }}</span>
                </div>
                <p v-if="s.body" class="row__body">{{ s.body }}</p>
                <div class="submission-row__foot">
                    <select
                        v-if="s.can?.triage"
                        class="field__select field__select--compact"
                        name="user_story_id"
                        aria-label="Covering story"
                        :value="s.user_story_id ?? ''"
                        @change="setStory(s, $event.target)"
                    >
                        <option value="">No story</option>
                        <option v-for="story in stories.items" :key="story.id" :value="story.id">{{ story.title }}</option>
                    </select>
                    <!-- Only a request without a story has a status of its own. -->
                    <template v-if="s.can?.triage && !s.user_story_id">
                        <button
                            v-if="s.status === 'declined'"
                            type="button"
                            class="btn"
                            @click="reopen(s)"
                        >Reopen</button>
                        <button
                            v-else
                            type="button"
                            class="btn"
                            @click="decline(s)"
                        >Decline</button>
                    </template>
                    <!-- Where the request ended up. -->
                    <router-link
                        v-if="s.user_story"
                        class="row__meta"
                        :to="`/projects/${slug}/stories/${s.user_story.slug}`"
                    >{{ s.user_story.title }}</router-link>
                    <button
                        v-if="s.can?.update"
                        type="button"
                        class="btn"
                        @click="openEdit(s)"
                    >Edit</button>
                </div>
            </li>
        </ul>

        <!-- The form writes through the store, so the list updates reactively;
             it only needs to close when the form is done. -->
        <SubmissionForm
            v-if="showForm"
            :slug="slug"
            :submission="editing"
            @close="close"
        />
    </div>
</template>
