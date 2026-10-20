<script setup>
import { computed, onMounted, ref } from 'vue';
import { dateRange } from '../../../shared/dates.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { SPRINT_GROUPS, STARTED_STATUSES, sprintStatusLabel } from '../sprintStatus.js';
import IconButton from '../../../shared/components/IconButton.vue';
import SprintForm from './SprintForm.vue';

// The Sprints page's list: one tab per state (Proposed, Running, Ready for
// review, Recent) with its count, and a name search that applies to every tab.
// All of it works on the project's sprints already in the store: switching
// tabs and searching never ask the server. Each sprint is a card (title, pill,
// meta, goal and, when running, the thin bar) that links to its sprint page;
// nothing folds out. A product owner plans a new sprint from the + at the top;
// the page then opens it.
const props = defineProps({
    slug: { type: String, required: true },
});

const emit = defineEmits(['created']);

const sprintsStore = useSprintsStore();
const bucket = sprintsStore.for(props.slug);
// A sprint changed by someone else, or its work (live.js), is tinted until its row is clicked.
const live = useLiveEventsStore();

onMounted(() => sprintsStore.load(props.slug));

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

// The tab shown: the one picked, else Running when something runs, else the
// first with sprints.
const chosen = ref(null);
const activeKey = computed(() => {
    if (chosen.value) return chosen.value;
    const count = (g) => bucket.sprints.filter((s) => g.statuses.includes(s.status)).length;
    if (count(SPRINT_GROUPS.find((g) => g.key === 'active'))) return 'active';
    return SPRINT_GROUPS.find((g) => count(g))?.key ?? SPRINT_GROUPS[0].key;
});
const active = computed(() => groups.value.find((g) => g.key === activeKey.value));

function pick(key) {
    chosen.value = key;
}

const planning = ref(false);

function created(sprint) {
    planning.value = false;
    chosen.value = groupOf(sprint.status ?? 'proposed');
    emit('created', sprint.slug);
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
            <li v-for="sprint in active.sprints" :key="sprint.slug">
                <router-link
                    :to="`/projects/${slug}/sprints/${sprint.slug}`"
                    :class="['row', 'row--link', { 'row--changed': live.isChanged(slug, `sprint:${sprint.slug}`) }]"
                    data-sprint
                    @click="live.seen(slug, `sprint:${sprint.slug}`)"
                >
                    <span class="row__main">
                        <span class="row__title">{{ sprint.name }}</span>
                        <span class="row__meta">{{ meta(sprint) }}</span>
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
                    ><span class="progress__fill" :style="{ width: `${done(sprint)}%` }"></span></span>
                </router-link>
            </li>
        </ul>

        <SprintForm v-if="planning" :slug="slug" @created="created" @close="planning = false" />
    </div>
</template>
