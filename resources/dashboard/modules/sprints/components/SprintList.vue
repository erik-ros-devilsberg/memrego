<script setup>
import { computed, onMounted, ref } from 'vue';
import { dateRange } from '../../../shared/dates.js';
import { usePolling } from '../../../shared/polling.js';
import { useSprintsStore } from '../stores/sprints.js';
import { SPRINT_GROUPS, STARTED_STATUSES, sprintStatusLabel } from '../sprintStatus.js';
import IconButton from '../../../shared/components/IconButton.vue';
import SprintForm from './SprintForm.vue';
import SprintPanel from './SprintPanel.vue';
import { closesFold } from '../../../shared/fold.js';

// The Sprints page's list: the sprints grouped by status, with a search on the
// name. A row folds the sprint out in place (SprintPanel); a click emits which
// sprint to open, or null to fold the open one closed, and the page keeps it in
// the URL. Approve and close fold back into the store, so a sprint moves
// between groups here without a reload. Every group keeps its header (a quiet
// placeholder when empty) so the page does not jump; only a search drops the
// empty ones. A product owner plans a new sprint from the + at the top.
const props = defineProps({
    slug: { type: String, required: true },
    selected: { type: String, default: null },
});

const emit = defineEmits(['select']);

function toggle(sprintSlug) {
    emit('select', sprintSlug === props.selected ? null : sprintSlug);
}

// A click on the open item's body (not on a control in it) folds it closed.
function closeOnBody(event) {
    if (closesFold(event)) emit('select', null);
}

const sprintsStore = useSprintsStore();
const bucket = sprintsStore.for(props.slug);

onMounted(() => sprintsStore.load(props.slug));
// Live: a sprint moves to its new group within about ten seconds.
usePolling(() => sprintsStore.load(props.slug, { silent: true }));

const search = ref('');

const groups = computed(() => {
    const q = search.value.trim().toLowerCase();
    const matching = bucket.sprints.filter((s) => !q || s.name.toLowerCase().includes(q));
    const all = SPRINT_GROUPS.map((group) => ({
        ...group,
        sprints: matching.filter((s) => group.statuses.includes(s.status)),
    }));
    return q ? all.filter((group) => group.sprints.length > 0) : all;
});

const planning = ref(false);

function created(sprint) {
    planning.value = false;
    emit('select', sprint.slug);
}

const pill = (status) => {
    const label = sprintStatusLabel(status);
    return label.charAt(0).toUpperCase() + label.slice(1);
};

// A running sprint's share of work packages done, as a percentage.
const done = (sprint) => (sprint.work_packages_count
    ? Math.round((sprint.work_packages_done_count / sprint.work_packages_count) * 100)
    : 0);

// A started sprint counts its work; one not started (or finished) its stories.
function meta(sprint) {
    const started = STARTED_STATUSES.includes(sprint.status) && sprint.work_packages_count > 0;
    const stories = sprint.stories_count ?? 0;
    const count = started
        ? `${sprint.work_packages_done_count} of ${sprint.work_packages_count} done`
        : `${stories} ${stories === 1 ? 'story' : 'stories'}`;
    const when = dateRange(sprint.start_date, sprint.end_date) || String(sprint.created_at ?? '').slice(0, 10);
    return [when, count].filter(Boolean).join(' · ');
}
</script>

<template>
    <div class="sprint-list">
        <div class="page-bar">
            <input
                v-model="search"
                class="field__input field__input--compact page-bar__fill"
                type="search"
                placeholder="Search sprints"
                aria-label="Search sprints"
            />
            <IconButton icon="search" label="Search" />
            <IconButton v-if="bucket.canCreate" icon="add" label="Plan a new sprint" class="page-bar__end" @click="planning = true" />
        </div>

        <p v-if="bucket.loading" class="row__meta">Loading sprints…</p>
        <p v-else-if="bucket.error" class="row__meta">Could not load sprints.</p>
        <p v-else-if="groups.length === 0" class="row__meta">No sprints match.</p>

        <div class="stack">
            <section v-for="group in groups" :key="group.key" :aria-label="group.title" data-sprint-group>
                <h3 class="section-title">{{ group.title }}</h3>
                <p v-if="group.sprints.length === 0" class="row__meta" data-empty>None right now.</p>
                <ul v-else class="rows">
                    <li v-for="sprint in group.sprints" :key="sprint.slug" :class="['fold', { 'fold--open': sprint.slug === selected }]">
                        <button
                            type="button"
                            class="row row--link"
                            :aria-expanded="sprint.slug === selected ? 'true' : 'false'"
                            data-sprint
                            @click="toggle(sprint.slug)"
                        >
                            <span class="row__main">
                                <span class="row__title">{{ sprint.name }}</span>
                                <span class="row__meta">{{ meta(sprint) }}</span>
                                <span
                                    v-if="sprint.status === 'in_progress'"
                                    class="progress progress--live progress--thin"
                                    role="progressbar"
                                    aria-label="Work packages done"
                                    :aria-valuenow="done(sprint)"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                ><span class="progress__fill" :style="{ width: `${done(sprint)}%` }"></span></span>
                            </span>
                            <span class="badge">{{ pill(sprint.status) }}</span>
                        </button>
                        <div v-if="sprint.slug === selected" class="fold__body" @click="closeOnBody">
                            <SprintPanel :key="sprint.slug" :slug="slug" :sprint-slug="sprint.slug" />
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <SprintForm v-if="planning" :slug="slug" @created="created" @close="planning = false" />
    </div>
</template>
