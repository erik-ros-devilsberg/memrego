<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiGet } from '../api.js';
import { SPRINT_GROUPS, sprintStatusLabel } from '../sprintStatus.js';

const props = defineProps({
    slug: { type: String, required: true },
});

const sprints = ref([]);
const loading = ref(true);
const loadError = ref(false);

async function load() {
    loading.value = true;
    loadError.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}/sprints`);
        sprints.value = Array.isArray(payload.data) ? payload.data : [];
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Bucket sprints by status into the configured display groups, dropping any
// group that ends up empty so the section stays compact.
const groups = computed(() =>
    SPRINT_GROUPS.map((group) => ({
        ...group,
        sprints: sprints.value.filter((s) => group.statuses.includes(s.status)),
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
        <p v-if="loading" class="sprint-list__status">Loading sprints…</p>
        <p v-else-if="loadError" class="sprint-list__status sprint-list__status--error">
            Could not load sprints.
        </p>
        <p v-else-if="sprints.length === 0" class="sprint-list__empty">
            No sprints yet.
        </p>

        <template v-else>
            <section v-for="group in groups" :key="group.key" class="sprint-group">
                <h3 class="sprint-group__title">{{ group.title }}</h3>
                <ul class="sprint-group__rows">
                    <li v-for="sprint in group.sprints" :key="sprint.slug" class="sprint-row">
                        <div class="sprint-row__main">
                            <span class="sprint-row__name">{{ sprint.name }}</span>
                            <span class="sprint-row__meta">
                                {{ sprint.stories_count }} stories
                                · <span :class="['badge', `badge--sprint-${sprint.status}`]">{{ statusLabel(sprint.status) }}</span>
                                <template v-if="sprint.shaped_by_name"> · shaped by {{ sprint.shaped_by_name }}</template>
                                <template v-if="sprint.created_at"> · {{ formatWhen(sprint.created_at) }}</template>
                            </span>
                        </div>
                        <router-link
                            class="sprint-row__open"
                            :to="`/projects/${slug}/sprints/${sprint.slug}`"
                        >Open</router-link>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
