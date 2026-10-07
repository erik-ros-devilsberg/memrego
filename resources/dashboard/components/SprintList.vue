<script setup>
import { computed, onMounted, ref } from 'vue';
import { dateRange } from '../dates.js';
import { useSprintsStore } from '../stores/sprints.js';
import { SPRINT_GROUPS, sprintStatusLabel } from '../sprintStatus.js';
import IconButton from './IconButton.vue';

// The Sprints page's list: the sprints grouped by status, with a search on the
// name. A row picks the sprint shown on the right; the page keeps the pick in
// the URL. Approve and close fold back into the store, so a sprint moves
// between groups here without a reload.
const props = defineProps({
    slug: { type: String, required: true },
    selected: { type: String, default: null },
});

const emit = defineEmits(['select']);

const sprintsStore = useSprintsStore();
const bucket = sprintsStore.for(props.slug);

onMounted(() => sprintsStore.load(props.slug));

const search = ref('');

const groups = computed(() => {
    const q = search.value.trim().toLowerCase();
    const matching = bucket.sprints.filter((s) => !q || s.name.toLowerCase().includes(q));
    return SPRINT_GROUPS.map((group) => ({
        ...group,
        sprints: matching.filter((s) => group.statuses.includes(s.status)),
    })).filter((group) => group.sprints.length > 0);
});

const pill = (status) => {
    const label = sprintStatusLabel(status);
    return label.charAt(0).toUpperCase() + label.slice(1);
};

// A started sprint counts its work; one not started (or finished) its stories.
function meta(sprint) {
    const started = ['approved', 'in_progress', 'review'].includes(sprint.status) && sprint.work_packages_count > 0;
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
                class="field__input field__input--compact submission-filters__search"
                type="search"
                placeholder="Search sprints"
                aria-label="Search sprints"
            />
            <IconButton icon="search" label="Search" />
        </div>

        <p v-if="bucket.loading" class="row__meta">Loading sprints…</p>
        <p v-else-if="bucket.error" class="row__meta">Could not load sprints.</p>
        <p v-else-if="bucket.sprints.length === 0" class="row__meta">No sprints yet.</p>
        <p v-else-if="groups.length === 0" class="row__meta">No sprints match.</p>

        <section v-for="group in groups" :key="group.key" class="sprint-group">
            <h3 class="sprint-group__title">{{ group.title }}</h3>
            <ul class="rows">
                <li v-for="sprint in group.sprints" :key="sprint.slug">
                    <button
                        type="button"
                        :class="['row', 'row--link', { 'row--selected': sprint.slug === selected }]"
                        :aria-current="sprint.slug === selected ? 'true' : undefined"
                        data-sprint
                        @click="emit('select', sprint.slug)"
                    >
                        <span class="row__main">
                            <span class="row__title">{{ sprint.name }}</span>
                            <span class="row__meta">{{ meta(sprint) }}</span>
                        </span>
                        <span class="badge">{{ pill(sprint.status) }}</span>
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>
