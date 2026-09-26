<script setup>
import { computed, onMounted } from 'vue';
import { useSprintsStore } from '../stores/sprints.js';
import { SPRINT_GROUPS, sprintStatusLabel } from '../sprintStatus.js';

const props = defineProps({
    slug: { type: String, required: true },
});

// The sprint list comes from the shared store; the slug is fixed for the
// component's life, so one reactive bucket drives the view. An approve/cancel in
// the detail view folds back into this bucket, so a sprint moves groups here too.
const sprintsStore = useSprintsStore();
const bucket = sprintsStore.for(props.slug);

onMounted(() => sprintsStore.load(props.slug));

// Bucket sprints by status into the configured display groups, dropping any
// group that ends up empty so the section stays compact.
const groups = computed(() =>
    SPRINT_GROUPS.map((group) => ({
        ...group,
        sprints: bucket.sprints.filter((s) => group.statuses.includes(s.status)),
    })).filter((group) => group.sprints.length > 0),
);

function statusLabel(status) {
    return sprintStatusLabel(status);
}

// Show just the date portion of the ISO timestamp; good enough for a list.
function formatWhen(value) {
    return value ? String(value).slice(0, 10) : '';
}
</script>

<template>
    <div class="sprint-list">
        <p v-if="bucket.loading" class="sprint-list__status">Loading sprints…</p>
        <p v-else-if="bucket.error" class="sprint-list__status sprint-list__status--error">
            Could not load sprints.
        </p>
        <p v-else-if="bucket.sprints.length === 0" class="sprint-list__empty">
            No sprints yet.
        </p>

        <template v-else>
            <section v-for="group in groups" :key="group.key" class="sprint-group">
                <h3 class="sprint-group__title">{{ group.title }}</h3>
                <ul class="rows">
                    <li v-for="sprint in group.sprints" :key="sprint.slug" class="row">
                        <div class="row__main">
                            <span class="row__title">{{ sprint.name }}</span>
                            <span class="row__meta">
                                {{ sprint.stories_count }} stories
                                · <span :class="['badge', `badge--sprint-${sprint.status}`]">{{ statusLabel(sprint.status) }}</span>
                                <template v-if="sprint.shaped_by_name"> · shaped by {{ sprint.shaped_by_name }}</template>
                                <template v-if="sprint.start_date && sprint.end_date"> · {{ sprint.start_date }} – {{ sprint.end_date }}</template>
                                <template v-else-if="sprint.created_at"> · {{ formatWhen(sprint.created_at) }}</template>
                            </span>
                        </div>
                        <router-link
                            :to="`/projects/${slug}/sprints/${sprint.slug}`"
                        >Open</router-link>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
