<script setup>
import { computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SprintList from '../components/SprintList.vue';
import SprintPanel from '../components/SprintPanel.vue';
import { useSprintsStore } from '../stores/sprints.js';

// The Sprints menu page: the grouped list on the left, the selected sprint on
// the right, as on Requests. The pick is kept in the URL (`?sprint=`); without
// one the running sprint is shown, else the first.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();
const sprintsStore = useSprintsStore();
const bucket = sprintsStore.for(props.slug);

onMounted(() => sprintsStore.load(props.slug));

const RUNNING = ['in_progress', 'review', 'approved'];

const selected = computed(() => {
    const asked = typeof route.query.sprint === 'string' ? route.query.sprint : '';
    if (asked) {
        return asked;
    }
    const running = RUNNING.map((status) => bucket.sprints.find((s) => s.status === status)).find(Boolean);
    return (running ?? bucket.sprints[0])?.slug ?? null;
});

function select(sprintSlug) {
    router.replace({ query: { ...route.query, sprint: sprintSlug } });
}
</script>

<template>
    <div data-section="sprints" class="columns columns--half">
        <section class="card">
            <SprintList :slug="slug" :selected="selected" @select="select" />
        </section>

        <div class="sticky">
            <SprintPanel v-if="selected" :key="selected" :slug="slug" :sprint-slug="selected" />
        </div>
    </div>
</template>
