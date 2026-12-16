<script setup>
import { computed, reactive } from 'vue';
import { dateRange } from '../../../shared/dates.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { SPRINT_GROUPS, STARTED_STATUSES, sprintStatusLabel } from '../sprintStatus.js';
import IconButton from '../../../shared/components/IconButton.vue';
import PopUp from '../../../shared/components/PopUp.vue';
import SprintForm from './SprintForm.vue';
import TabStrip from '../../../shared/components/TabStrip.vue';

// The Sprints page's list: one tab per state (Proposed, Running, Ready for
// review, Recent) with its count, and a name search that applies to every tab.
// All of it works on the project's sprints already in the store: switching
// tabs and searching never ask the server. Each sprint is a card (title, pill,
// meta, goal and, when running, the thin bar) that links to its sprint page;
// nothing folds out. A product owner plans a new sprint from the + at the top
// (the sprints store's `new` dialog); the page then opens it.
defineProps({
    slug: { type: String, required: true },
});

const emit = defineEmits(['created']);

// The project's sprints are the sprints store's, loaded with the project.
const sprintsStore = useSprintsStore();
// A sprint changed by someone else, or its work (live.js), is tinted until its row is clicked.
const live = useLiveEventsStore();

// The list's own state: the search and the tab picked (null: the default one).
const state = reactive({ search: '', chosen: null });

const groups = computed(() => {
    const q = state.search.trim().toLowerCase();
    const matching = sprintsStore.items.filter((s) => !q || s.name.toLowerCase().includes(q));
    return SPRINT_GROUPS.map((group) => ({
        ...group,
        sprints: matching.filter((s) => group.statuses.includes(s.status)),
    }));
});

const groupOf = (status) => SPRINT_GROUPS.find((g) => g.statuses.includes(status))?.key ?? null;

// The tab shown: the one picked, else Running when something runs, else the
// first with sprints.
const activeKey = computed(() => {
    if (state.chosen) return state.chosen;
    const count = (g) => sprintsStore.items.filter((s) => g.statuses.includes(s.status)).length;
    if (count(SPRINT_GROUPS.find((g) => g.key === 'active'))) return 'active';
    return SPRINT_GROUPS.find((g) => count(g))?.key ?? SPRINT_GROUPS[0].key;
});
const active = computed(() => groups.value.find((g) => g.key === activeKey.value));

const tabs = computed(() => groups.value.map((g) => ({ key: g.key, label: `${g.title} ${g.sprints.length}` })));

function pick(key) {
    state.chosen = key;
}

function created(sprint) {
    sprintsStore.show(null);
    state.chosen = groupOf(sprint.status ?? 'proposed');
    emit('created', sprint.slug);
}

const pill = (status) => {
    const label = sprintStatusLabel(status);
    return label.charAt(0).toUpperCase() + label.slice(1);
};

// A running sprint's share of work packages done, as a percentage.
const share = (part, total) => (total ? Math.round((part / total) * 100) : 0);
const done = (sprint) => share(sprint.work_packages_done_count, sprint.work_packages_count);
const claimed = (sprint) => share(sprint.work_packages_in_progress_count, sprint.work_packages_count);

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
                v-model="state.search"
                class="field__input field__input--compact page-bar__fill"
                type="search"
                placeholder="Search sprints"
                name="q"
                aria-label="Search sprints"
            />
            <IconButton icon="search" label="Search" data-action="search" />
            <IconButton v-if="sprintsStore.canCreate" icon="add" label="Plan a new sprint" class="page-bar__end" data-action="plan-a-new-sprint" @click="sprintsStore.show('new')" />
        </div>

        <TabStrip :model-value="activeKey" :tabs="tabs" label="Sprint states" @update:model-value="pick" />

        <p v-if="sprintsStore.loading" class="row__meta">Loading sprints…</p>
        <p v-else-if="sprintsStore.error" class="row__meta">Could not load sprints.</p>
        <p v-else-if="active.sprints.length === 0 && state.search.trim()" class="row__meta">No sprints match.</p>
        <p v-else-if="active.sprints.length === 0" class="row__meta" data-empty>None right now.</p>
        <ul v-else class="rows" role="tabpanel">
            <li v-for="sprint in active.sprints" :key="sprint.slug">
                <router-link
                    :to="`/projects/${slug}/sprints/${sprint.slug}`"
                    :class="['row', 'row--link', { 'row--changed': live.isChanged(slug, `sprint:${sprint.slug}`) }]"
                    data-sprint
                    @click="live.seen(slug, `sprint:${sprint.slug}`)"
                >
                    <span class="row__main">
                        <span class="row__title">{{ sprint.name }}</span>
                        <span class="row__meta"><span class="row__slug">{{ sprint.slug }}</span> · {{ meta(sprint) }}</span>
                    </span>
                    <span class="badge">{{ pill(sprint.status) }}</span>
                    <p v-if="sprint.goal" class="prose">{{ sprint.goal }}</p>
                    <span
                        v-if="sprint.status === 'in_progress'"
                        class="progress progress--live progress--thin"
                        role="progressbar"
                        aria-label="Work packages done"
                        :aria-valuenow="done(sprint)"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <span class="progress__fill" :style="{ width: `${done(sprint)}%` }"></span>
                        <span v-if="claimed(sprint)" class="progress__fill progress__fill--claimed" :style="{ width: `${claimed(sprint)}%` }"></span>
                    </span>
                </router-link>
            </li>
        </ul>

        <PopUp v-if="sprintsStore.dialog === 'new'" title="Plan a new sprint" @close="sprintsStore.show(null)">
            <SprintForm @saved="created" @cancel="sprintsStore.show(null)" />
        </PopUp>
    </div>
</template>
