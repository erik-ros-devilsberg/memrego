<script setup>
import { onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import SprintList from '../components/SprintList.vue';
import { useSprintsStore } from '../stores/sprints.js';

// The Sprints menu page: one centred, grouped list whose cards open the sprint
// pages. An old link that still carries `?sprint=` goes on to that page, and a
// newly planned sprint opens on its page.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const router = useRouter();
const sprintsStore = useSprintsStore();

const sprintPage = (sprintSlug) => `/projects/${props.slug}/sprints/${sprintSlug}`;

if (typeof route.query.sprint === 'string' && route.query.sprint) {
    router.replace(sprintPage(route.query.sprint));
}

onMounted(() => sprintsStore.load(props.slug));

function created(sprintSlug) {
    router.push(sprintPage(sprintSlug));
}
</script>

<template>
    <div data-section="sprints" class="list-page">
        <section class="card">
            <SprintList :slug="slug" @created="created" />
        </section>
    </div>
</template>
