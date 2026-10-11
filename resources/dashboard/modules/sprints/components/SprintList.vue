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

// The Sprints page's list: one tab per state (Proposed, Running, Ready for
// review, Recent) with its count, and a name search that applies to every tab.
// All of it works on the project's sprints already in the store: switching
// tabs and searching never ask the server. A row folds the sprint out in place
// (SprintPanel); a click emits which sprint to open, or null to fold it closed,
// and the page keeps it in the URL. The open sprint's tab is the one shown, so
// when a sprint moves state its tab follows. A product owner plans a new sprint
// from the + at the top.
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
    return SPRINT_GROUPS.map((group) => ({
        ...group,
        sprints: matching.filter((s) => group.statuses.includes(s.status)),
    }));
});

const groupOf = (status) => SPRINT_GROUPS.find((g) => g.statuses.includes(status))?.key ?? null;

// The tab shown: the open sprint's, else the one picked, else Running when
// something runs, else the first with sprints.
const chosen = ref(null);
const activeKey = computed(() => {
    const open = bucket.sprints.find((s) => s.slug === props.selected);
    if (open) return groupOf(open.status);
    if (chosen.value) return chosen.value;
    const count = (g) => bucket.sprints.filter((s) => g.statuses.includes(s.status)).length;
    if (count(SPRINT_GROUPS.find((g) => g.key === 'active'))) return 'active';
    return SPRINT_GROUPS.find((g) => count(g))?.key ?? SPRINT_GROUPS[0].key;
});
const active = computed(() => groups.value.find((g) => g.key === activeKey.value));

// Picking another tab folds the open sprint closed.
function pick(key) {
    chosen.value = key;
    if (props.selected) emit('select', null);
}

const planning = ref(false);

function created(sprint) {
    planning.value = false;
    chosen.value = groupOf(sprint.status ?? 'proposed');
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

        <nav class="tabs" role="tablist" aria-label="Sprint states">
            <button
                v-for="group in groups"
                :key="group.key"
                type="button"
                role="tab"
                :class="['tabs__tab', { 'tabs__tab--active': group.key === activeKey }]"
                :aria-selected="group.key === activeKey ? 'true' : 'false'"
                @click="pick(group.key)"
            >{{ group.title }} {{ group.sprints.length }}</button>
        </nav>

        <p v-if="bucket.loading" class="row__meta">Loading sprints…</p>
        <p v-else-if="bucket.error" class="row__meta">Could not load sprints.</p>
        <p v-else-if="active.sprints.length === 0 && search.trim()" class="row__meta">No sprints match.</p>
        <p v-else-if="active.sprints.length === 0" class="row__meta" data-empty>None right now.</p>
        <ul v-else class="rows" role="tabpanel">
            <li v-for="sprint in active.sprints" :key="sprint.slug" :class="['fold', { 'fold--open': sprint.slug === selected }]">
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

        <SprintForm v-if="planning" :slug="slug" @created="created" @close="planning = false" />
    </div>
</template>
