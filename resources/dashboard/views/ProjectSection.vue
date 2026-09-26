<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import StoryList from '../components/StoryList.vue';
import SprintList from '../components/SprintList.vue';
import SubmissionList from '../components/SubmissionList.vue';

// One project list on its own, full width: the Requests, Stories and Sprints
// menu pages. The route picks which list through the `section` prop.
const props = defineProps({
    slug: { type: String, required: true },
    section: { type: String, required: true },
});

const SECTIONS = {
    submissions: { title: 'Requests', list: SubmissionList },
    stories: { title: 'User stories', list: StoryList },
    sprints: { title: 'Sprints', list: SprintList },
};

const current = computed(() => SECTIONS[props.section]);

// The requests list keeps its filters in the URL query, so a filtered view can
// be reloaded and shared. Other lists have no filters.
const route = useRoute();
const router = useRouter();
const filters = computed(() => ({
    status: typeof route.query.status === 'string' ? route.query.status : '',
    type: typeof route.query.type === 'string' ? route.query.type : '',
    q: typeof route.query.q === 'string' ? route.query.q : '',
}));

function setFilters(next) {
    const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value));
    router.replace({ query });
}
</script>

<template>
    <div :data-section="section" class="project-detail__section card">
        <h2 class="project-detail__section-title">{{ current.title }}</h2>
        <SubmissionList
            v-if="section === 'submissions'"
            :slug="slug"
            :filters="filters"
            @update:filters="setFilters"
        />
        <component :is="current.list" v-else :slug="slug" />
    </div>
</template>
