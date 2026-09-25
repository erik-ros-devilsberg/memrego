<script setup>
import { computed } from 'vue';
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
</script>

<template>
    <div :data-section="section" class="project-detail__section card">
        <h2 class="project-detail__section-title">{{ current.title }}</h2>
        <component :is="current.list" :slug="slug" />
    </div>
</template>
