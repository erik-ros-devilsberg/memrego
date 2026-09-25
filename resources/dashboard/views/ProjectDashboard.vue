<script setup>
import StoryList from '../components/StoryList.vue';
import SprintList from '../components/SprintList.vue';
import SubmissionList from '../components/SubmissionList.vue';

// The project's Dashboard page: requests on the left, the work on the right.
defineProps({
    slug: { type: String, required: true },
});
</script>

<template>
    <div class="project-detail__sections">
        <div class="project-detail__column project-detail__column--left">
            <div data-section="submissions" class="project-detail__section card">
                <h2 class="project-detail__section-title">Requests</h2>
                <SubmissionList :slug="slug" />
            </div>
        </div>

        <div class="project-detail__column project-detail__column--right">
            <div data-section="stories" class="project-detail__section card">
                <h2 class="project-detail__section-title">User stories</h2>
                <StoryList :slug="slug" />
            </div>
            <div data-section="sprints" class="project-detail__section card">
                <h2 class="project-detail__section-title">Sprints</h2>
                <SprintList :slug="slug" />
            </div>
        </div>
    </div>
</template>
