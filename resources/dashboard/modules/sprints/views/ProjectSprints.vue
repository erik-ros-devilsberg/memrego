<script setup>
import { computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SprintList from '../components/SprintList.vue';
import { useSprintsStore } from '../stores/sprints.js';

// The Sprints menu page: one centred, grouped list whose open sprint folds out
// in place, as on Requests. The open sprint is kept in the URL (`?sprint=`).
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();
const sprintsStore = useSprintsStore();

onMounted(() => sprintsStore.load(props.slug));

const selected = computed(() => (typeof route.query.sprint === 'string' && route.query.sprint) || null);

// Open a sprint, or fold the open one closed (null).
function select(sprintSlug) {
    const { sprint, ...rest } = route.query;
    router.replace({ query: sprintSlug ? { ...rest, sprint: sprintSlug } : rest });
}
</script>

<template>
    <div data-section="sprints" class="list-page">
        <section class="card">
            <SprintList :slug="slug" :selected="selected" @select="select" />
        </section>
    </div>
</template>
